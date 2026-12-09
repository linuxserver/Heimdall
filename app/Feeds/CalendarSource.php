<?php

namespace App\Feeds;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;
use Throwable;

/**
 * heimdall-gusgato: a shared, read-only calendar from a secret iCal address
 * (Google Calendar's "Secret address in iCal format"). The address is a
 * credential: it lives only in CALENDAR_ICS_URL and is never logged or shown.
 * Only event times and titles reach the dashboard.
 */
class CalendarSource extends Source
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_EVENTS = 60;

    public function interval(): int
    {
        return 900;
    }

    public function configured(): bool
    {
        $url = (string) $this->config('calendar.ics_url');

        return str_starts_with($url, 'https://') || str_starts_with($url, 'webcal://');
    }

    public function fetch(?array $previous): array
    {
        $url = preg_replace('#^webcal://#', 'https://', (string) $this->config('calendar.ics_url'));
        try {
            $response = Http::timeout(15)->withHeaders(['Accept' => 'text/calendar'])->get($url);
        } catch (ConnectionException) {
            throw new FeedError('Could not reach the calendar.');
        }
        if ($response->status() === 404) {
            throw new FeedError('The calendar address was not found (404). It may have been reset in Google Calendar.');
        }
        if (! $response->successful()) {
            throw new FeedError('The calendar answered '.$response->status().'.');
        }
        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw new FeedError('The calendar is larger than 5 MB.');
        }

        return ['days' => $this->days($body)];
    }

    /**
     * Turn an iCalendar file into events for the next N days, grouped by day,
     * with recurring events expanded. Public so tests can feed it a file.
     */
    public function days(string $ics, ?DateTimeImmutable $from = null): array
    {
        $tz = new DateTimeZone($this->timezone());
        $start = ($from ?? new DateTimeImmutable('now', $tz))->setTimezone($tz)->setTime(0, 0);
        $days = max(1, min(31, (int) $this->config('calendar.days', 7)));
        $end = $start->modify('+'.$days.' days');

        try {
            $calendar = Reader::read($ics, Reader::OPTION_FORGIVING);
            if (! $calendar instanceof VCalendar) {
                throw new FeedError('That address is not a calendar.');
            }
            $expanded = $calendar->expand($start, $end, $tz);
        } catch (FeedError $e) {
            throw $e;
        } catch (Throwable) {
            throw new FeedError('Could not read the calendar file.');
        }

        $events = [];
        foreach ($expanded->select('VEVENT') as $event) {
            if (! isset($event->DTSTART) || strtoupper((string) ($event->STATUS ?? '')) === 'CANCELLED') {
                continue;
            }
            $allDay = ! $event->DTSTART->hasTime();
            $eventStart = DateTimeImmutable::createFromInterface($event->DTSTART->getDateTime($tz))->setTimezone($tz);
            if (isset($event->DTEND)) {
                $eventEnd = DateTimeImmutable::createFromInterface($event->DTEND->getDateTime($tz))->setTimezone($tz);
            } elseif (isset($event->DURATION)) {
                $eventEnd = $eventStart->add($event->DURATION->getDateInterval());
            } else {
                $eventEnd = $allDay ? $eventStart->modify('+1 day') : $eventStart;
            }
            if ($allDay) {
                // Floating dates: read them in the dashboard's zone.
                $eventStart = new DateTimeImmutable($event->DTSTART->getDateTime()->format('Y-m-d'), $tz);
                $eventEnd = $eventEnd > $eventStart ? new DateTimeImmutable($eventEnd->format('Y-m-d'), $tz) : $eventStart->modify('+1 day');
            }

            $title = trim(preg_replace('/\s+/u', ' ', (string) ($event->SUMMARY ?? '')));
            $events[] = [
                'start' => $eventStart,
                'end' => $eventEnd,
                'all_day' => $allDay,
                'title' => $title === '' ? 'Busy' : mb_substr($title, 0, 120),
            ];
        }
        usort($events, fn ($a, $b) => [$b['all_day'], $a['start']] <=> [$a['all_day'], $b['start']]);

        // One entry per day in the window. A multi-day all-day event shows on every day it covers.
        $out = [];
        $count = 0;
        for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
            $next = $day->modify('+1 day');
            $items = [];
            foreach ($events as $e) {
                $touches = $e['all_day']
                    ? ($e['start'] < $next && $e['end'] > $day)
                    : ($e['start'] >= $day && $e['start'] < $next) || ($day == $start && $e['start'] < $day && $e['end'] > $day);
                if (! $touches || $count >= self::MAX_EVENTS) {
                    continue;
                }
                $items[] = [
                    'title' => $e['title'],
                    'all_day' => $e['all_day'],
                    'time' => $e['all_day'] ? null : $this->clock($e['start']),
                    'end' => $e['all_day'] ? null : $this->clock($e['end']),
                ];
                $count++;
            }
            $out[] = ['date' => $day->format('Y-m-d'), 'events' => $items];
        }

        return $out;
    }

    private function clock(DateTimeImmutable $time): string
    {
        return $time->format('g:i A');
    }
}

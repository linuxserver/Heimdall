<?php

namespace Tests\Feature;

use App\Feed;
use App\Feeds\CalendarSource;
use App\User;
use App\Widget;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * heimdall-gusgato: live widgets (weather, internet, calendar). Sources are
 * fetched by `gusgato:feeds` and cached; the dashboard only reads the cache.
 */
class LiveWidgetsTest extends TestCase
{
    use RefreshDatabase;

    private const ICS_URL = 'https://calendar.google.com/calendar/ical/secret-token-123/basic.ics';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Cache::flush();
        config([
            'gusgato.dash' => 'glass',
            'gusgato.feeds.timezone' => 'America/New_York',
            'gusgato.feeds.weather.lat' => null,
            'gusgato.feeds.weather.lon' => null,
            'gusgato.feeds.internet.api_key' => null,
            'gusgato.feeds.internet.username' => null,
            'gusgato.feeds.internet.password' => null,
            'gusgato.feeds.calendar.ics_url' => null,
        ]);
    }

    private function actAs(): User
    {
        $user = User::factory()->create(['password' => null]);
        $this->withSession(['current_user' => $user]);

        return $user;
    }

    private function weatherBody(): array
    {
        return [
            'current' => ['temperature_2m' => 41.6, 'apparent_temperature' => 36.2, 'relative_humidity_2m' => 60, 'weather_code' => 3, 'wind_speed_10m' => 9.4, 'is_day' => 1],
            'daily' => [
                'time' => ['2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12'],
                'weather_code' => [3, 61, 0, 71, 2],
                'temperature_2m_max' => [44.1, 47, 39, 33.5, 40],
                'temperature_2m_min' => [35, 38, 30, 28, 31],
                'precipitation_probability_max' => [10, 80, 0, 60, 5],
                'sunrise' => ['2026-12-08T07:05', '2026-12-09T07:06', '2026-12-10T07:07', '2026-12-11T07:08', '2026-12-12T07:08'],
                'sunset' => ['2026-12-08T16:28', '2026-12-09T16:28', '2026-12-10T16:28', '2026-12-11T16:29', '2026-12-12T16:29'],
            ],
        ];
    }

    private function health(string $wan = 'ok'): array
    {
        return ['meta' => ['rc' => 'ok'], 'data' => [
            ['subsystem' => 'wan', 'status' => $wan, 'isp_name' => 'Verizon Fios', 'wan_ip' => '203.0.113.7',
                'uptime_stats' => ['WAN' => ['availability' => 99.9861, 'latency_average' => 9]]],
            ['subsystem' => 'www', 'status' => $wan === 'ok' ? 'ok' : 'error', 'latency' => 8, 'uptime' => 360000, 'drops' => 2,
                'xput_down' => 912.44, 'xput_up' => 880.1, 'speedtest_ping' => 4, 'speedtest_lastrun' => 1765180800],
        ]];
    }

    private function configureInternet(array $extra = []): void
    {
        config(['gusgato.feeds.internet.url' => 'https://192.168.1.1', 'gusgato.feeds.internet.api_key' => 'view-only-key'] + $extra);
    }

    public function test_nothing_is_set_up_by_default_and_the_endpoint_says_so(): void
    {
        $this->actAs();

        $this->artisan('gusgato:feeds')->assertSuccessful();

        $response = $this->getJson('/widgets/data')->assertOk();
        foreach (['weather', 'internet', 'calendar'] as $key) {
            $response->assertJsonPath("feeds.$key.configured", false);
            $response->assertJsonPath("feeds.$key.data", null);
        }
        Http::assertNothingSent();
    }

    public function test_weather_is_fetched_cached_and_served_without_the_location(): void
    {
        config(['gusgato.feeds.weather.lat' => '40.7081', 'gusgato.feeds.weather.lon' => '-73.9571']);
        Http::fake(['api.open-meteo.com/*' => Http::response($this->weatherBody())]);
        $this->actAs();

        $this->artisan('gusgato:feeds')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r['latitude'] == 40.7081 && $r['temperature_unit'] === 'fahrenheit'
            && $r['timezone'] === 'America/New_York');
        $json = $this->getJson('/widgets/data')->assertOk()
            ->assertJsonPath('feeds.weather.ok', true)
            ->assertJsonPath('feeds.weather.data.now.temp', 42)
            ->assertJsonPath('feeds.weather.data.now.label', 'Overcast')
            ->assertJsonPath('feeds.weather.data.days.1.label', 'Light rain')
            ->assertJsonPath('feeds.weather.data.sunset', '4:28 PM')
            ->getContent();
        $this->assertStringNotContainsString('40.70', $json);
        $this->assertStringNotContainsString('73.95', $json);
    }

    public function test_a_failed_refresh_keeps_the_last_good_data_and_a_safe_message(): void
    {
        config(['gusgato.feeds.weather.lat' => '40.7', 'gusgato.feeds.weather.lon' => '-73.9']);
        Http::fakeSequence('api.open-meteo.com/*')
            ->push($this->weatherBody())
            ->push('nope', 503);

        $this->artisan('gusgato:feeds --force')->assertSuccessful();
        $this->artisan('gusgato:feeds --force')->assertSuccessful();

        $feed = Feed::find('weather');
        $this->assertFalse($feed->ok);
        $this->assertSame('The weather service answered 503.', $feed->error);
        $this->assertSame(42, $feed->data['now']['temp']);
    }

    public function test_sources_are_only_fetched_when_due(): void
    {
        config(['gusgato.feeds.weather.lat' => '40.7', 'gusgato.feeds.weather.lon' => '-73.9']);
        Http::fake(['api.open-meteo.com/*' => Http::response($this->weatherBody())]);

        $this->artisan('gusgato:feeds')->expectsOutputToContain('ok')->assertSuccessful();
        $this->artisan('gusgato:feeds')->expectsOutputToContain('skipped')->assertSuccessful();
        Http::assertSentCount(1);

        $this->travel(11)->minutes();
        $this->artisan('gusgato:feeds')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_internet_reads_unifi_health_with_the_api_key(): void
    {
        $this->configureInternet();
        Http::fake(['192.168.1.1/proxy/network/api/s/default/stat/health' => Http::response($this->health())]);

        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->hasHeader('X-API-KEY', 'view-only-key'));
        $data = Feed::find('internet')->data;
        $this->assertSame('up', $data['status']);
        $this->assertSame('Verizon Fios', $data['isp']);
        $this->assertSame(8, $data['latency_ms']);
        $this->assertSame(912.4, $data['speedtest']['down_mbps']);
        $this->assertSame(99.99, $data['availability']);
        $this->assertSame([], $data['outages']);
        $this->assertStringNotContainsString('203.0.113.7', json_encode($data));
    }

    public function test_internet_records_an_outage_from_start_to_end(): void
    {
        $this->configureInternet();
        Http::fakeSequence('192.168.1.1/*')
            ->push($this->health())
            ->push($this->health('error'))
            ->push($this->health('error'))
            ->push($this->health());

        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();
        $this->assertSame('down', Feed::find('internet')->data['status']);
        $this->travel(1)->minutes();
        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();

        $outages = Feed::find('internet')->data['outages'];
        $this->assertCount(1, $outages);
        $this->assertNotNull($outages[0]['end']);
        $this->assertSame(120, strtotime($outages[0]['end']) - strtotime($outages[0]['start']));
    }

    public function test_a_refused_key_without_an_account_explains_the_fix(): void
    {
        $this->configureInternet();
        Http::fake(['192.168.1.1/*' => Http::response(['meta' => ['rc' => 'error']], 401)]);

        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();

        $this->assertStringContainsString('UNIFI_USERNAME', Feed::find('internet')->error);
    }

    public function test_a_refused_key_falls_back_to_the_view_only_account(): void
    {
        $this->configureInternet(['gusgato.feeds.internet.username' => 'dashboard', 'gusgato.feeds.internet.password' => 'pw']);
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '/api/auth/login')) {
                return Http::response(['ok' => true], 200, ['Set-Cookie' => 'TOKEN=session-abc; path=/; secure; httponly']);
            }
            if ($r->hasHeader('Cookie', 'TOKEN=session-abc')) {
                return Http::response($this->health());
            }

            return Http::response([], 401);
        });

        $this->artisan('gusgato:feeds --only=internet')->assertSuccessful();

        $this->assertTrue(Feed::find('internet')->ok);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/auth/login') && $r['username'] === 'dashboard');
    }

    public function test_calendar_expands_recurring_events_for_the_next_seven_days(): void
    {
        $days = app(CalendarSource::class)->days($this->ics(), new DateTimeImmutable('2026-12-08 15:00', new DateTimeZone('America/New_York')));

        $this->assertCount(7, $days);
        $this->assertSame('2026-12-08', $days[0]['date']);
        $this->assertSame([['title' => 'Climbing', 'all_day' => false, 'time' => '7:00 PM', 'end' => '8:00 PM']], $days[0]['events']);
        $this->assertSame('Dinner at Lilia', $days[1]['events'][0]['title']);
        $this->assertSame('6:00 PM', $days[1]['events'][0]['time']);
        $this->assertSame([], $days[2]['events'], 'EXDATE removes Thursday climbing');
        foreach ([3, 4, 5] as $i) {
            $this->assertSame("Eva's parents visiting", $days[$i]['events'][0]['title']);
            $this->assertTrue($days[$i]['events'][0]['all_day']);
        }
        $this->assertSame([], $days[6]['events']);
        $this->assertStringNotContainsString('Cancelled thing', json_encode($days));
        $this->assertStringNotContainsString('Outside window', json_encode($days));
    }

    public function test_calendar_errors_never_show_the_secret_address(): void
    {
        config(['gusgato.feeds.calendar.ics_url' => self::ICS_URL]);
        Http::fake(['calendar.google.com/*' => Http::response('gone', 404)]);
        $this->seed();
        $this->actAs();

        $this->artisan('gusgato:feeds --only=calendar')->assertSuccessful();

        $json = $this->getJson('/widgets/data')->assertOk()
            ->assertJsonPath('feeds.calendar.configured', true)
            ->assertJsonPath('feeds.calendar.ok', false)
            ->getContent();
        $this->assertStringContainsString('404', $json);
        $this->assertStringNotContainsString('secret-token-123', $json);
        $this->assertStringNotContainsString('secret-token-123', $this->get('/')->getContent());
    }

    public function test_calendar_fetch_is_cached_for_both_users(): void
    {
        config(['gusgato.feeds.calendar.ics_url' => self::ICS_URL]);
        Http::fake(['calendar.google.com/*' => Http::response($this->ics())]);

        $this->artisan('gusgato:feeds --only=calendar')->assertSuccessful();

        $this->assertTrue(Feed::find('calendar')->ok);
        $this->actAs();
        $this->getJson('/widgets/data')->assertJsonPath('feeds.calendar.ok', true);
        $this->actAs();
        $this->getJson('/widgets/data')->assertJsonPath('feeds.calendar.ok', true);
    }

    public function test_live_widgets_can_be_saved_and_are_drawn_on_the_dash(): void
    {
        $this->seed();
        $user = $this->actAs();

        $this->putJson('/widgets', ['widgets' => [
            ['type' => 'weather', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 4, 'config' => ['tag' => 'x']],
            ['type' => 'internet', 'x' => 4, 'y' => 0, 'w' => 4, 'h' => 4],
            ['type' => 'calendar', 'x' => 8, 'y' => 0, 'w' => 4, 'h' => 5],
        ]])->assertOk();

        $this->assertSame(['weather', 'internet', 'calendar'], Widget::where('user_id', $user->id)->orderBy('x')->pluck('type')->all());
        $this->assertSame([], Widget::where('user_id', $user->id)->first()->config);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-live="weather"', $html);
        $this->assertStringContainsString('id="live-data"', $html);
        $this->assertStringContainsString('data-add="tpl-calendar"', $html);
    }

    public function test_the_scheduler_runs_the_feeds_every_minute(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString('gusgato:feeds', Artisan::output());
    }

    private function ics(): string
    {
        return <<<'ICS'
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Google Inc//Google Calendar 70.9054//EN
BEGIN:VTIMEZONE
TZID:America/New_York
BEGIN:STANDARD
DTSTART:19701101T020000
RRULE:FREQ=YEARLY;BYMONTH=11;BYDAY=1SU
TZOFFSETFROM:-0400
TZOFFSETTO:-0500
TZNAME:EST
END:STANDARD
BEGIN:DAYLIGHT
DTSTART:19700308T020000
RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=2SU
TZOFFSETFROM:-0500
TZOFFSETTO:-0400
TZNAME:EDT
END:DAYLIGHT
END:VTIMEZONE
BEGIN:VEVENT
DTSTART;TZID=America/New_York:20261103T190000
DTEND;TZID=America/New_York:20261103T200000
RRULE:FREQ=WEEKLY;BYDAY=TU,TH
EXDATE;TZID=America/New_York:20261210T190000
SUMMARY:Climbing
UID:a1@google.com
END:VEVENT
BEGIN:VEVENT
DTSTART;VALUE=DATE:20261211
DTEND;VALUE=DATE:20261214
SUMMARY:Eva's parents visiting
UID:a2@google.com
END:VEVENT
BEGIN:VEVENT
DTSTART:20261209T230000Z
DTEND:20261210T003000Z
SUMMARY:Dinner at Lilia
UID:a3@google.com
END:VEVENT
BEGIN:VEVENT
DTSTART:20261212T150000Z
DTEND:20261212T160000Z
SUMMARY:Cancelled thing
STATUS:CANCELLED
UID:a4@google.com
END:VEVENT
BEGIN:VEVENT
DTSTART:20261220T150000Z
DTEND:20261220T160000Z
SUMMARY:Outside window
UID:a5@google.com
END:VEVENT
END:VCALENDAR
ICS;
    }
}

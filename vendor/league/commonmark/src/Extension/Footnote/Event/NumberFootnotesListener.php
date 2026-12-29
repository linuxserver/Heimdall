<?php

/*
 * This file is part of the league/commonmark package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 * (c) Rezo Zero / Ambroise Maupate
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace League\CommonMark\Extension\Footnote\Event;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Footnote\Node\FootnoteRef;
use League\CommonMark\Normalizer\TextNormalizer;
use League\CommonMark\Reference\Reference;

final class NumberFootnotesListener
{
    public function onDocumentParsed(DocumentParsedEvent $event): void
    {
        $document   = $event->getDocument();
        $normalizer = new TextNormalizer();
        $refs       = [];
        $reserved   = [];
        $counters   = [];
        $suffixes   = [];
        $backrefs   = [];

        // Reserve even labels which appear later, using the same normalization as ReferenceMap.
        foreach ($document->iterator() as $node) {
            if (! $node instanceof FootnoteRef) {
                continue;
            }

            $key            = $normalizer->normalize($node->getReference()->getLabel());
            $refs[]         = [$node, $key];
            $reserved[$key] = true;
        }

        foreach ($refs as [$node, $key]) {
            $existingReference = $node->getReference();
            $label             = $existingReference->getLabel();

            if (isset($counters[$label])) {
                $counter = $counters[$label];
                // Labels which normalize the same share a counter so they don't re-scan each other's suffixes
                do {
                    $candidate  = $label . '__' . ++$suffixes[$key];
                    $normalized = $normalizer->normalize($candidate);
                } while (isset($reserved[$normalized]));

                $reserved[$normalized] = true;
                $label                 = $candidate;
            } else {
                $counter          = \count($counters) + 1;
                $counters[$label] = $counter;
                $suffixes[$key] ??= 1;
            }

            // rewrite reference title to use a numeric link
            $newReference = new Reference(
                $label,
                $existingReference->getDestination(),
                (string) $counter
            );

            // Override reference with numeric link
            $node->setReference($newReference);
            $document->getReferenceMap()->add($newReference);

            /*
             * Store created references for creating FootnoteBackrefs.
             *
             * These are collected into a plain array keyed by the exact destination rather than
             * written straight into $document->data: destinations are built from user-supplied
             * labels, and Data treats both "." and "/" as key path delimiters. Using them as
             * paths would let distinct labels collapse onto a shared entry, or nest one label's
             * entry inside another's.
             */
            $backrefs[$existingReference->getDestination()][] = $newReference;
        }

        $document->data->set('footnote/backrefs', $backrefs);
    }
}

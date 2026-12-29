<?php

declare(strict_types=1);

/*
 * This file is part of the league/commonmark package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace League\CommonMark\Extension\Embed\Bridge;

use Embed\Embed as EmbedLib;
use Embed\Extractor;
use League\CommonMark\Exception\MissingDependencyException;
use League\CommonMark\Extension\Embed\Embed;
use League\CommonMark\Extension\Embed\EmbedAdapterInterface;

final class OscaroteroEmbedAdapter implements EmbedAdapterInterface
{
    private EmbedLib $embedLib;

    private ?\Closure $onError;

    private float $retrySeconds;

    /**
     * @param (callable(\Throwable, list<Embed>): void)|null $onError      Called with each error and the embeds which use the fallback because of it
     * @param float                                          $retrySeconds If any URL fails, fetch them one by one until this many seconds have passed since the start
     */
    public function __construct(?EmbedLib $embed = null, ?callable $onError = null, float $retrySeconds = 5.0)
    {
        if ($embed === null) {
            if (! \class_exists(EmbedLib::class)) {
                throw new MissingDependencyException('The embed/embed package is not installed. Please install it with Composer to use this adapter.');
            }

            $embed = new EmbedLib();
        }

        $this->embedLib     = $embed;
        $this->onError      = $onError === null ? null : \Closure::fromCallable($onError);
        $this->retrySeconds = $retrySeconds;
    }

    /**
     * {@inheritDoc}
     */
    public function updateEmbeds(array $embeds): void
    {
        $retryUntil = \hrtime(true) + $this->retrySeconds * 1e9;
        $embeds     = \array_values($embeds);

        try {
            $extractors = $this->embedLib->getMulti(...\array_map(static fn (Embed $embed): string => $embed->getUrl(), $embeds));
        } catch (\Throwable $e) {
            // The library rejects the whole batch if any URL in it fails
            $this->updateOneByOne($embeds, $e, $retryUntil);

            return;
        }

        foreach ($extractors as $i => $extractor) {
            $this->updateEmbed($embeds[$i], static fn (): Extractor => $extractor);
        }
    }

    /**
     * @param list<Embed> $embeds
     */
    private function updateOneByOne(array $embeds, \Throwable $batchError, float $retryUntil): void
    {
        // Fetching a lone URL again would only repeat the same error
        if (\count($embeds) > 1) {
            // The pages of the failed batch contain reference cycles, and most of their memory isn't visible to PHP
            \gc_collect_cycles();

            while ($embeds !== [] && \hrtime(true) < $retryUntil) {
                $embed = \array_shift($embeds);
                $this->updateEmbed($embed, fn (): Extractor => $this->embedLib->get($embed->getUrl()));
            }
        }

        if ($embeds !== []) {
            $this->reportError($batchError, $embeds);
        }
    }

    /**
     * @param \Closure(): Extractor $getExtractor
     */
    private function updateEmbed(Embed $embed, \Closure $getExtractor): void
    {
        try {
            // Reading the code may send another request
            $code = $getExtractor()->code;
        } catch (\Throwable $e) {
            $this->reportError($e, [$embed]);

            return;
        }

        if ($code !== null) {
            $embed->setEmbedCode($code->html);
        }
    }

    /**
     * @param list<Embed> $embeds
     */
    private function reportError(\Throwable $error, array $embeds): void
    {
        if ($this->onError !== null) {
            ($this->onError)($error, $embeds);
        }
    }
}

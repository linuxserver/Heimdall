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

namespace League\CommonMark\Extension\Embed;

/**
 * Passes only the first few embeds of a document to the decorated adapter, leaving the rest without any embed code
 *
 * @internal
 */
final class LimitingAdapter implements EmbedAdapterInterface
{
    private EmbedAdapterInterface $decorated;

    private int $maxEmbeds;

    public function __construct(EmbedAdapterInterface $decorated, int $maxEmbeds)
    {
        $this->decorated = $decorated;
        $this->maxEmbeds = $maxEmbeds;
    }

    /**
     * {@inheritDoc}
     */
    public function updateEmbeds(array $embeds): void
    {
        $this->decorated->updateEmbeds(\array_slice($embeds, 0, $this->maxEmbeds));
    }
}

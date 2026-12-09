<?php

namespace App\Feeds;

use RuntimeException;

/** A failure whose message is safe to show on the dashboard. */
class FeedError extends RuntimeException
{
}

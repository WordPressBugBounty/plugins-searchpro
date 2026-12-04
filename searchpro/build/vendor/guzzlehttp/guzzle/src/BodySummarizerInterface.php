<?php

namespace BerqWP\Dependencies\GuzzleHttp;

use BerqWP\Dependencies\Psr\Http\Message\MessageInterface;
interface BodySummarizerInterface
{
    /**
     * Returns a summarized message body.
     */
    public function summarize(MessageInterface $message): ?string;
}

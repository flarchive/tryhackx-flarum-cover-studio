<?php

namespace TryHackX\CoverStudio\Support;

use Illuminate\Cache\RateLimiter;
use Psr\Log\LoggerInterface;

class RateCounter
{
    protected bool $told = false;

    public function __construct(protected RateLimiter $limiter, protected LoggerInterface $logger)
    {
    }

    public function hit(string $name, int $id, int $seconds): int
    {
        try {
            return $this->limiter->hit("tryhackx-cover-studio.$name:$id", $seconds);
        } catch (\Throwable $e) {
            if (!$this->told) {
                $this->told = true;
                $this->logger->warning('Cover Studio: the cache does not work, so the limits of uploads are off', ['exception' => $e]);
            }

            return 0;
        }
    }
}

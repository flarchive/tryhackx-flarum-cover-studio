<?php

namespace TryHackX\CoverStudio\Support;

class AvatarApplyGuard
{
    private bool $applying = false;

    public function applying(): bool
    {
        return $this->applying;
    }

    public function begin(): void
    {
        $this->applying = true;
    }

    public function end(): void
    {
        $this->applying = false;
    }
}

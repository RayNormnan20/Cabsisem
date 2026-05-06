<?php

namespace App\Filament\Resources\AbonosResource\Pages\Concerns;

trait HasResponsiveMobileView
{
    protected bool $useResponsiveMobileView = true;

    protected function shouldEnableResponsiveMobileView(): bool
    {
        return (bool) session('is_mobile_device', false)
            && $this->useResponsiveMobileView;
    }
}

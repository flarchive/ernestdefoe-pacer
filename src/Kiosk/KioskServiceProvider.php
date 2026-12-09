<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Kiosk;

use ErnestDefoe\Pacer\Credits\CreditBank;
use Flarum\Foundation\AbstractServiceProvider;

/** Registered only while Kiosk is enabled (extend.php). */
class KioskServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(CreditBank::class, KioskCreditBank::class);
    }
}

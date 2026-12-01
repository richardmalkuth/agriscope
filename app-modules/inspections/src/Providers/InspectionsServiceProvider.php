<?php

namespace Modules\Inspections\Providers;

use Illuminate\Support\ServiceProvider;

class InspectionsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../../routes/inspections-routes.php');
    }
}

<?php

namespace Modules\CustomerFeedback\Providers;

use Illuminate\Support\ServiceProvider;

class CustomerFeedbackServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../../routes/customer-feedback-routes.php');
    }
}

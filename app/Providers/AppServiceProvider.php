<?php

namespace App\Providers;


use App\Models\Business;
use App\Models\Transaction;
use App\Models\User;
use App\Observers\ModelActivityObserver;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (! function_exists('display_currency')) {
            require_once app_path('Support/currency_helpers.php');
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            $host = request()->getHost();
            if (in_array($host, ['app.quisat.com', 'www.app.quisat.com', 'quisat.com', 'www.quisat.com'], true)) {
                config([
                    'app.debug' => false,
                    'app.env' => 'production',
                ]);
                $this->app['env'] = 'production';
            }
        }

        if (! $this->app->environment(['local', 'testing'])) {
            URL::forceScheme('https');
        }

        VerifyEmail::createUrlUsing(function (object $notifiable): string {
            return URL::temporarySignedRoute(
                'quisat.verification.verify',
                Carbon::now()->addMinutes((int) Config::get('auth.verification.expire', 60)),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ]
            );
        });

        View::composer('*', function ($view) {
            // Mail templates pass their own $business. Overwriting it here swaps in
            // the logged-in user's church (or null), so registration alerts show the wrong business.
            $viewName = $view->name();
            if (str_starts_with($viewName, 'mail.') || str_starts_with($viewName, 'mail::') || str_starts_with($viewName, 'emails.')) {
                return;
            }

            if (Auth::check()) {
                // Refresh the business relationship to ensure we have the latest data
                $user = Auth::user();
                $user->load(['business.businessCategory']);
                $view->with('business', $user->business);
            } else {
                $view->with('business', null);
            }
        });

         // Register observers
         User::observe(ModelActivityObserver::class);
         Business::observe(ModelActivityObserver::class);
         Transaction::observe(ModelActivityObserver::class);

         
    }
}

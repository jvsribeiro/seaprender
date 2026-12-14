<?php

namespace App\Providers;

use App\Contracts\LessonAssistant;
use App\Models\User;
use App\Support\Ai\OpenAiLessonAssistant;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LessonAssistant::class, OpenAiLessonAssistant::class);

        ServeCommand::$passthroughVariables = [...ServeCommand::$passthroughVariables, 'TEMP', 'TMP'];
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('administer', fn (User $user): bool => $user->isAdmin());

        // The confirmation e-mail greets the person by name and says what comes after the link.
        VerifyEmail::toMailUsing(fn (User $user, string $url): MailMessage => (new MailMessage)
            ->subject('Confirme seu e-mail no ZeraFase')
            ->markdown('mail.confirm-email', [
                'name' => $user->firstName(),
                'url' => $url,
                'minutes' => config('auth.verification.expire', 60),
            ]));
    }
}

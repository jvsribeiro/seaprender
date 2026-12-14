<?php

namespace App\Providers;

use App\Contracts\LessonAssistant;
use App\Models\User;
use App\Support\Ai\OpenAiLessonAssistant;
use App\Support\ClassroomProgress;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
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

        View::composer(config('livewire.component_layout'), function ($view): void {
            $student = auth()->user();
            if ($student instanceof User && $student->isStudent()) {
                $view->with('studentProgress', ClassroomProgress::forStudent($student));
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace Zifala\Carabdheer;

use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Support\ServiceProvider;
use Throwable;
use Zifala\Carabdheer\Console\InstallCommand;
use Zifala\Carabdheer\Security\AuthListeners;
use Zifala\Carabdheer\Security\IpBlock;
use Zifala\Carabdheer\Security\RequestWatcher;
use Zifala\Carabdheer\Security\Rules;
use Zifala\Carabdheer\Security\SecurityReporter;
use Zifala\Carabdheer\Watch\MassActions;
use Zifala\Carabdheer\Watch\PrivilegeListeners;

class CarabdheerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/carabdheer.php', 'carabdheer');

        $this->app->singleton(Client::class, fn (Application $app) => new Client(
            (string) $app['config']->get('carabdheer.key'),
            (string) $app['config']->get('carabdheer.url'),
            (int) $app['config']->get('carabdheer.timeout'),
        ));
        $this->app->singleton(ExceptionReporter::class);
        $this->app->singleton(Buffer::class);
        $this->app->singleton(LastQuery::class);
        $this->app->singleton(Rules::class);
        $this->app->singleton(SecurityReporter::class);
        $this->app->singleton(MassActions::class);
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/carabdheer.php' => config_path('carabdheer.php')], 'carabdheer-config');

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class]);
        }

        $this->app->make('events')->subscribe($this->app->make(MassActions::class));
        $this->app->make('events')->subscribe($this->app->make(Listeners::class));
        $this->app->make('events')->subscribe($this->app->make(AuthListeners::class));
        $this->app->make('events')->subscribe($this->app->make(PrivilegeListeners::class));
        $this->app->terminating(function (): void {
            $this->app->make(MassActions::class)->report();
            $this->app->make(SecurityReporter::class)->reportDropped();
            $this->app->make(Buffer::class)->flush();
        });

        $kernel = $this->app->bound(HttpKernel::class) ? $this->app->make(HttpKernel::class) : null;

        if ($kernel instanceof Kernel) {
            $kernel->prependMiddleware(RequestWatcher::class);
            $kernel->appendMiddlewareToGroup('web', IpBlock::class);
            $kernel->appendMiddlewareToGroup('api', IpBlock::class);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->send(null, fn (): array => [$this->app->make(DatabaseStats::class)->read()]))->everyFiveMinutes()->name('carabdheer:database-stats');
            $schedule->call(fn () => $this->send('probe', fn (): array => $this->app->make(DatabaseProbe::class)->events()))->everyFiveMinutes()->name('carabdheer:db-probe');
            $schedule->call(fn () => $this->send('posture', fn (): array => [$this->app->make(Posture::class)->event()]))->daily()->name('carabdheer:posture');
            $schedule->call(fn () => $this->send('dependencies', fn (): array => $this->app->make(Dependencies::class)->events()))->daily()->name('carabdheer:dependencies');
            $schedule->call(fn () => $this->send('dependencies', fn (): array => $this->app->make(Dependencies::class)->events(onlyWhenChanged: true)))->everyFiveMinutes()->name('carabdheer:dependencies-changed');
            $schedule->call(fn () => $this->enabled('security') ? $this->app->make(Rules::class)->signatures() : null)->hourly()->name('carabdheer:rules');
        });

        $handler = $this->app->make(ExceptionHandler::class);

        if ($handler instanceof Handler) {
            $handler->reportable(function (Throwable $exception): void {
                $this->app->make(ExceptionReporter::class)->report($exception);
            });
        }
    }

    /** @param  Closure(): list<array<string, mixed>|null>  $events */
    private function send(?string $feature, Closure $events): void
    {
        if (! $this->enabled($feature)) {
            return;
        }

        $buffer = $this->app->make(Buffer::class);

        foreach (array_filter($events()) as $event) {
            $buffer->push($event);
        }

        $buffer->flush();
    }

    private function enabled(?string $feature): bool
    {
        return $this->app->make(Client::class)->enabled() && ($feature === null || config("carabdheer.{$feature}.enabled", true));
    }
}

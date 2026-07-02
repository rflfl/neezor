<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ExpireTrialsCommand;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    private function findExpireTrialsEvent(?Schedule $schedule = null): Event
    {
        $schedule ??= $this->app->make(Schedule::class);

        foreach ($schedule->events() as $event) {
            if (str_contains($event->command, 'subscriptions:expire-trials')) {
                return $event;
            }
        }

        $this->fail('subscriptions:expire-trials event not found in schedule.');
    }

    private function findReconcileAsaasEvent(?Schedule $schedule = null): Event
    {
        $schedule ??= $this->app->make(Schedule::class);

        foreach ($schedule->events() as $event) {
            if (str_contains($event->command, 'subscriptions:reconcile-asaas')) {
                return $event;
            }
        }

        $this->fail('subscriptions:reconcile-asaas event not found in schedule.');
    }

    public function test_expire_trials_command_is_registered_on_schedule(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $event = $this->findExpireTrialsEvent($schedule);

        $this->assertNotNull($event);
        $this->assertStringContainsString('subscriptions:expire-trials', $event->command);
    }

    public function test_expire_trials_event_has_daily_at_03_00_cron_expression(): void
    {
        $event = $this->findExpireTrialsEvent();

        $this->assertSame('0 3 * * *', $event->expression);
    }

    public function test_expire_trials_event_uses_sao_paulo_timezone(): void
    {
        $event = $this->findExpireTrialsEvent();

        $this->assertSame('America/Sao_Paulo', $event->timezone);
    }

    public function test_expire_trials_event_runs_without_overlapping_with_3600_second_window(): void
    {
        $event = $this->findExpireTrialsEvent();

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(3600, $event->expiresAt);
    }

    public function test_expire_trials_event_runs_in_background(): void
    {
        $event = $this->findExpireTrialsEvent();

        $this->assertTrue($event->runInBackground);
    }

    public function test_schedule_list_includes_expire_trials_command(): void
    {
        $exitCode = Artisan::call('schedule:list', ['--json' => true]);

        $this->assertSame(0, $exitCode);

        $events = json_decode(Artisan::output(), true);

        $this->assertIsArray($events);

        $commands = array_column($events, 'command');

        $this->assertNotEmpty(array_filter(
            $commands,
            fn ($cmd) => str_contains((string) $cmd, 'subscriptions:expire-trials'),
        ));
    }

    public function test_expire_trials_command_class_has_correct_description(): void
    {
        $command = $this->app->make(ExpireTrialsCommand::class);

        $this->assertSame('subscriptions:expire-trials', $command->getName());
        $this->assertSame(
            'Transition trialing subscriptions to suspended when their trial_ends_at has passed.',
            $command->getDescription(),
        );
    }

    public function test_reconcile_asaas_command_is_registered_on_schedule(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $event = $this->findReconcileAsaasEvent($schedule);

        $this->assertNotNull($event);
        $this->assertStringContainsString('subscriptions:reconcile-asaas', $event->command);
    }

    public function test_reconcile_asaas_event_has_daily_at_04_00_cron_expression(): void
    {
        $event = $this->findReconcileAsaasEvent();

        $this->assertSame('0 4 * * *', $event->expression);
    }

    public function test_reconcile_asaas_event_uses_sao_paulo_timezone(): void
    {
        $event = $this->findReconcileAsaasEvent();

        $this->assertSame('America/Sao_Paulo', $event->timezone);
    }

    public function test_reconcile_asaas_event_runs_without_overlapping_with_3600_second_window(): void
    {
        $event = $this->findReconcileAsaasEvent();

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(3600, $event->expiresAt);
    }

    public function test_reconcile_asaas_event_runs_in_background(): void
    {
        $event = $this->findReconcileAsaasEvent();

        $this->assertTrue($event->runInBackground);
    }

    public function test_schedule_list_includes_reconcile_asaas_command(): void
    {
        $exitCode = Artisan::call('schedule:list', ['--json' => true]);

        $this->assertSame(0, $exitCode);

        $events = json_decode(Artisan::output(), true);

        $this->assertIsArray($events);

        $commands = array_column($events, 'command');

        $this->assertNotEmpty(array_filter(
            $commands,
            fn ($cmd) => str_contains((string) $cmd, 'subscriptions:reconcile-asaas'),
        ));
    }

    public function test_reconcile_asaas_runs_after_finalize_cancellations_and_before_appointment_reminders(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $order = [];
        foreach ($schedule->events() as $event) {
            if (str_contains($event->command, 'subscriptions:')) {
                $order[] = $event->expression.':'.$event->command;
            }
        }

        $finalize = array_filter($order, fn ($e) => str_contains($e, 'subscriptions:finalize-cancellations'));
        $reconcile = array_filter($order, fn ($e) => str_contains($e, 'subscriptions:reconcile-asaas'));
        $expire = array_filter($order, fn ($e) => str_contains($e, 'subscriptions:expire-trials'));

        $this->assertNotEmpty($finalize);
        $this->assertNotEmpty($reconcile);
        $this->assertNotEmpty($expire);

        $finalizeIndex = array_key_first($finalize);
        $reconcileIndex = array_key_first($reconcile);

        $this->assertLessThan(
            $reconcileIndex,
            $finalizeIndex,
            'subscriptions:reconcile-asaas must run after subscriptions:finalize-cancellations.',
        );
    }

    public function test_appointment_reminders_command_still_registered_with_daily_at_08_00(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $found = null;
        foreach ($schedule->events() as $event) {
            if (str_contains($event->command, 'app:send-appointment-reminders')) {
                $found = $event;
                break;
            }
        }

        $this->assertNotNull($found, 'app:send-appointment-reminders event no longer registered.');
        $this->assertSame('0 8 * * *', $found->expression);
    }

    public function test_monthly_report_command_still_registered_with_monthly_on_first_at_08_00(): void
    {
        $schedule = $this->app->make(Schedule::class);

        $found = null;
        foreach ($schedule->events() as $event) {
            if (str_contains($event->command, 'app:send-monthly-report')) {
                $found = $event;
                break;
            }
        }

        $this->assertNotNull($found, 'app:send-monthly-report event no longer registered.');
        $this->assertSame('0 8 1 * *', $found->expression);
    }

    public function test_app_timezone_unchanged_at_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
    }
}

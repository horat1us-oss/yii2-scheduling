<?php

declare(strict_types=1);

namespace Horat1us\Yii\Schedule\Console;

use Carbon\Carbon;
use Horat1us\Yii\Schedule\Contracts\TaskInterface;
use Horat1us\Yii\Schedule\Events\AfterTaskEvent;
use Horat1us\Yii\Schedule\Events\BeforeTaskEvent;
use Horat1us\Yii\Schedule\ScheduleManager;
use Horat1us\Yii\Schedule\TaskRunner;
use yii\base\Action;
use yii\console\ExitCode;
use yii\di\Instance;
use yii\helpers\Console;
use yii\mutex\Mutex;

/**
 * Action that runs all due scheduled tasks.
 *
 * Usage: php yii schedule/run
 *        php yii schedule/run --currentTime="2025-01-01 12:00:00"
 */
class RunAction extends Action
{
    /**
     * @var Mutex|array|string|null Mutex that lets only one run per minute execute the due tasks:
     * an instance, a definition or an application component ID. `null` runs without a lock.
     */
    public Mutex|array|string|null $mutex = null;

    private ScheduleManager $scheduleManager;
    private TaskRunner $taskRunner;

    public function __construct(
        $id,
        $controller,
        ?ScheduleManager $scheduleManager = null,
        ?TaskRunner $taskRunner = null,
        $config = [],
    ) {
        parent::__construct($id, $controller, $config);
        $this->scheduleManager = $scheduleManager ?? \Yii::$container->get(ScheduleManager::class);
        $this->taskRunner = $taskRunner ?? \Yii::$container->get(TaskRunner::class);
    }

    public function run(): int
    {
        $dateTime = Carbon::parse($this->controller->currentTime);
        $minute = $dateTime->format('Y-m-d H:i');

        if (!$this->acquireMinute($minute)) {
            $this->controller->stdout("Another scheduler already runs {$minute}\n", Console::FG_YELLOW);
            return ExitCode::OK;
        }

        $dueTasks = $this->scheduleManager->getDueTasks($dateTime);

        if (empty($dueTasks)) {
            $this->controller->stdout("No tasks are due at {$dateTime->toDateTimeString()}\n", Console::FG_YELLOW);
            return ExitCode::OK;
        }

        $this->controller->stdout(
            sprintf("Running %d task(s) at %s\n\n", count($dueTasks), $dateTime->toDateTimeString()),
            Console::FG_CYAN,
        );

        // Attach output handlers to events
        $this->attachEventHandlers();

        // Run all due tasks
        $this->taskRunner->runTasks($dueTasks, $dateTime);

        $this->controller->stdout("\nAll tasks completed.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /**
     * The lock is never released: it expires by itself, so a scheduler starting later in the same minute skips it.
     */
    private function acquireMinute(string $minute): bool
    {
        if ($this->mutex === null) {
            return true;
        }

        $mutex = Instance::ensure($this->mutex, Mutex::class);
        try {
            return $mutex->acquire("schedule/run/{$minute}");
        } catch (\Exception $exception) {
            \Yii::error("Schedule lock for {$minute} failed, running without it: {$exception->getMessage()}", 'schedule');
            return true;
        }
    }

    private function attachEventHandlers(): void
    {
        // Output task start
        $this->taskRunner->on(TaskRunner::EVENT_BEFORE_TASK, function (BeforeTaskEvent $event) {
            $description = $event->task->getDescription() ?? 'Unnamed task';
            $commandCount = count($event->task->getCommands());

            $this->controller->stdout("→ Starting: ", Console::FG_CYAN);
            $this->controller->stdout("{$description} ({$commandCount} command(s))\n");
        });

        // Output task completion
        $this->taskRunner->on(TaskRunner::EVENT_AFTER_TASK, function (AfterTaskEvent $event) {
            $description = $event->task->getDescription() ?? 'Unnamed task';
            $executionTime = round($event->executionTime, 2);
            $success = $event->isSuccessful();

            if ($success) {
                $this->controller->stdout("✓ Success: ", Console::FG_GREEN);
                $this->controller->stdout("{$description} ({$executionTime}s)\n");
            } else {
                $this->controller->stdout($event->timedOut ? "✗ Timed out: " : "✗ Failed: ", Console::FG_RED);
                $this->controller->stdout("{$description} ({$executionTime}s)\n");

                // Show error output
                $errorOutput = $event->getErrorOutput();
                if ($errorOutput !== '') {
                    $this->controller->stdout("  Error: {$errorOutput}\n", Console::FG_RED);
                }
            }
        });
    }
}

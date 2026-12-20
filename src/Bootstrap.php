<?php

declare(strict_types=1);

namespace Horat1us\Yii\Schedule;

use Horat1us\Yii\Schedule\Behaviors\LoggingBehavior;
use Horat1us\Yii\Schedule\Console\Controller;
use Horat1us\Yii\Schedule\Console\RunAction;
use yii\base\Application;
use yii\base\BootstrapInterface;
use yii\console\Application as ConsoleApplication;
use yii\mutex\Mutex;

/**
 * Bootstrap class for the scheduling package.
 *
 * This class automatically:
 * - Registers the schedule console controller
 * - Configures ScheduleManager as a singleton in the DI container
 * - Attaches LoggingBehavior to TaskRunner
 * - Passes the optional mutex to the run action
 *
 * Usage in config/console.php:
 * ```php
 * return [
 *     'bootstrap' => [
 *         Horat1us\Yii\Schedule\Bootstrap::class,
 *     ],
 *     // ... other config
 * ];
 * ```
 */
class Bootstrap implements BootstrapInterface
{
    /**
     * @var string The controller map key for the schedule controller
     */
    public string $controllerMapKey = 'schedule';

    /**
     * @var bool Whether to attach LoggingBehavior to TaskRunner
     */
    public bool $enableLogging = true;

    /**
     * @var array|string LoggingBehavior definition attached to TaskRunner when logging is enabled,
     * e.g. `['class' => LoggingBehavior::class, 'logStart' => false, 'logOutput' => false]`
     */
    public array|string $loggingBehavior = LoggingBehavior::class;

    /**
     * @var Mutex|array|string|null Mutex passed to `schedule/run` so that only one run per minute executes
     * the due tasks: an instance, a definition or an application component ID. `null` runs without a lock.
     */
    public Mutex|array|string|null $mutex = null;

    public function bootstrap($app): void
    {
        // Only register controller in console applications
        if ($app instanceof ConsoleApplication && !array_key_exists($this->controllerMapKey, $app->controllerMap)) {
            $app->controllerMap[$this->controllerMapKey] = Controller::class;
        }

        // Register ScheduleManager as singleton
        \Yii::$container->setSingleton(ScheduleManager::class);

        // Register TaskRunner with optional logging behavior
        \Yii::$container->setSingleton(TaskRunner::class, function () {
            $runner = new TaskRunner();

            if ($this->enableLogging) {
                $runner->attachBehavior('logging', $this->loggingBehavior);
            }

            return $runner;
        });

        // Register TaskEvaluator
        \Yii::$container->setSingleton(TaskEvaluator::class);

        if ($this->mutex !== null) {
            \Yii::$container->set(RunAction::class, ['mutex' => $this->mutex]);
        }
    }
}

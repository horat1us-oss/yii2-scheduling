<?php

declare(strict_types=1);

namespace Horat1us\Yii\Schedule\Tests\Unit\Console;

use Horat1us\Yii\Schedule\Bootstrap;
use Horat1us\Yii\Schedule\Console\Controller;
use Horat1us\Yii\Schedule\Console\RunAction;
use Horat1us\Yii\Schedule\Contracts\TaskInterface;
use Horat1us\Yii\Schedule\ScheduleManager;
use Horat1us\Yii\Schedule\TaskRunner;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use yii\console\ExitCode;
use yii\di\Container;
use yii\mutex\Mutex;

#[AllowMockObjectsWithoutExpectations]
class RunActionLockTest extends TestCase
{
    private Controller&MockObject $controller;
    private ScheduleManager&MockObject $scheduleManager;
    private TaskRunner&MockObject $taskRunner;
    private Mutex&MockObject $mutex;

    protected function setUp(): void
    {
        parent::setUp();

        $this->controller = $this->createMock(Controller::class);
        $this->controller->currentTime = '2025-01-01 12:00:30';
        $this->scheduleManager = $this->createMock(ScheduleManager::class);
        $this->taskRunner = $this->createMock(TaskRunner::class);
        $this->mutex = $this->createMock(Mutex::class);
    }

    protected function tearDown(): void
    {
        \Yii::$container = new Container();
        parent::tearDown();
    }

    public function testAcquiredLockRunsDueTasks(): void
    {
        $this->mutex->expects($this->once())
            ->method('acquire')
            ->with('schedule/run/2025-01-01 12:00')
            ->willReturn(true);
        $this->mutex->expects($this->never())->method('release');
        $this->expectTasksToRun();

        $this->assertSame(ExitCode::OK, $this->createAction($this->mutex)->run());
    }

    public function testHeldLockSkipsTheRun(): void
    {
        $this->mutex->method('acquire')->willReturn(false);
        $this->scheduleManager->expects($this->never())->method('getDueTasks');
        $this->taskRunner->expects($this->never())->method('on');
        $this->taskRunner->expects($this->never())->method('runTasks');
        $this->controller->expects($this->once())
            ->method('stdout')
            ->with("Another scheduler already runs 2025-01-01 12:00\n", $this->anything());

        $this->assertSame(ExitCode::OK, $this->createAction($this->mutex)->run());
    }

    public function testFailingMutexIsLoggedAndTasksRun(): void
    {
        $this->mutex->method('acquire')->willThrowException(new \RuntimeException('Connection refused'));
        $this->expectTasksToRun();

        $this->assertSame(ExitCode::OK, $this->createAction($this->mutex)->run());

        $messages = \Yii::getLogger()->messages;
        $this->assertSame(
            'Schedule lock for 2025-01-01 12:00 failed, running without it: Connection refused',
            end($messages)[0],
        );
    }

    public function testWithoutMutexTasksRun(): void
    {
        $this->expectTasksToRun();

        $this->assertSame(ExitCode::OK, $this->createAction(null)->run());
    }

    public function testBootstrapPassesMutexToRunAction(): void
    {
        $bootstrap = new Bootstrap();
        $bootstrap->mutex = $this->mutex;
        $bootstrap->bootstrap(\Yii::$app);

        $action = (new Controller('schedule', \Yii::$app))->createAction('run');

        $this->assertInstanceOf(RunAction::class, $action);
        $this->assertSame($this->mutex, $action->mutex);
    }

    private function createAction(?Mutex $mutex): RunAction
    {
        return new RunAction('run', $this->controller, $this->scheduleManager, $this->taskRunner, [
            'mutex' => $mutex,
        ]);
    }

    private function expectTasksToRun(): void
    {
        $task = $this->createStub(TaskInterface::class);
        $this->scheduleManager->expects($this->once())->method('getDueTasks')->willReturn([$task]);
        $this->taskRunner->expects($this->once())->method('runTasks')->with([$task]);
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Tasks\TaskService;
use Illuminate\Console\Command;

class NotifyTaskDueDates extends Command
{
    protected $signature = 'tasks:notify-due';

    protected $description = 'Send due-today and overdue task notifications without duplicating earlier alerts';

    public function handle(TaskService $tasks): int
    {
        $sent = $tasks->notifyDueAndOverdue();
        $this->info("Task due-date notifications processed ({$sent}).");

        return self::SUCCESS;
    }
}

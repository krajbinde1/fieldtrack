<x-filament-panels::page>
    @include('filament.partials.task-management-theme')
    @php $counts = $this->counts(); @endphp
    <div class="sn-task">
        <div class="sn-task-kpis">
            <a class="sn-task-kpi sn-task-kpi--blue" href="{{ \App\Filament\Pages\AllTeamTasks::getUrl(['status' => 'all']) }}">
                <span class="sn-task-kpi-icon">☰</span>
                <strong>{{ $counts['total'] }}</strong>
                <span>Total Tasks</span>
            </a>
            <a class="sn-task-kpi sn-task-kpi--orange" href="{{ \App\Filament\Pages\AllTeamTasks::getUrl(['status' => 'pending']) }}">
                <span class="sn-task-kpi-icon">◷</span>
                <strong>{{ $counts['pending'] }}</strong>
                <span>Pending Tasks</span>
            </a>
            <a class="sn-task-kpi sn-task-kpi--green" href="{{ \App\Filament\Pages\AllTeamTasks::getUrl(['status' => 'completed']) }}">
                <span class="sn-task-kpi-icon">✓</span>
                <strong>{{ $counts['completed'] }}</strong>
                <span>Completed Tasks</span>
            </a>
            <a class="sn-task-kpi sn-task-kpi--red" href="{{ \App\Filament\Pages\AllTeamTasks::getUrl(['status' => 'overdue']) }}">
                <span class="sn-task-kpi-icon">!</span>
                <strong>{{ $counts['overdue'] }}</strong>
                <span>Overdue Tasks</span>
            </a>
        </div>
        <div class="sn-task-nav">
            @if ($this->canAssign())
                <a href="{{ \App\Filament\Pages\AssignTask::getUrl() }}">Assign Task</a>
            @endif
            <a href="{{ \App\Filament\Pages\MyTasks::getUrl() }}">My Tasks</a>
            <a href="{{ \App\Filament\Pages\AllTeamTasks::getUrl() }}">All Team Tasks</a>
            <a href="{{ \App\Filament\Pages\CenterWiseTasks::getUrl() }}">Center-wise Tasks</a>
            <a href="{{ \App\Filament\Pages\TeamWiseTasks::getUrl() }}">Team-wise Tasks</a>
        </div>
    </div>
</x-filament-panels::page>

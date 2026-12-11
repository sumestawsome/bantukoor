<?php

namespace App\Providers;

use App\Models\DesignReference;
use App\Models\Division;
use App\Models\Event;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskStatusLog;
use App\Models\TaskUpload;
use App\Policies\DesignReferencePolicy;
use App\Policies\DivisionPolicy;
use App\Policies\EventPolicy;
use App\Policies\TaskPolicy;
use App\Services\RiskEngineService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(Event::class, EventPolicy::class);
        Gate::policy(Division::class, DivisionPolicy::class);
        Gate::policy(DesignReference::class, DesignReferencePolicy::class);

        $invalidateRisk = fn () => RiskEngineService::bumpCacheVersion();
        Task::saved($invalidateRisk);
        Task::deleted($invalidateRisk);
        TaskChecklist::saved($invalidateRisk);
        TaskChecklist::deleted($invalidateRisk);
        TaskUpload::saved($invalidateRisk);
        TaskUpload::deleted($invalidateRisk);
        TaskStatusLog::created($invalidateRisk);
    }
}

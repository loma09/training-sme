<?php

namespace App\Providers;

use App\Models\Department;
use App\Models\Position;
use App\Models\Team;
use App\Models\TrainingCategory;
use App\Observers\TrainingAuditObserver;
use App\Policies\OrganizationPolicy;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Department::class, OrganizationPolicy::class);
        Gate::policy(Position::class, OrganizationPolicy::class);
        Gate::policy(Team::class, OrganizationPolicy::class);
        Gate::policy(TrainingCategory::class, OrganizationPolicy::class);

        foreach (array_keys(TrainingAuditObserver::FIELDS) as $model) {
            $model::observe(TrainingAuditObserver::class);
        }

        Table::configureUsing(function (Table $table): void {
            $table->modifyUngroupedRecordActionsUsing(
                fn (Action $action): Action => $action->button()->outlined()->size(Size::Small),
            );
        });
    }
}

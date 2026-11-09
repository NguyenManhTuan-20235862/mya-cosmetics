<?php
namespace App\Providers;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;
class HorizonServiceProvider extends HorizonApplicationServiceProvider {
    protected function gate(): void { Gate::define('viewHorizon', fn ($user) => $user->isAdmin() && filled($user->getAppAuthenticationSecret())); }
    protected function authorization(): void {
        $this->gate();
        // Explicit callback also protects the dashboard in local environment.
        Horizon::auth(fn ($request) => $request->user() && Gate::allows('viewHorizon', $request->user()));
    }
}

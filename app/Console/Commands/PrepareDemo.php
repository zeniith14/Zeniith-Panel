<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WorkOrder;
use App\Support\PermissionCatalog;
use App\Support\Plugins\PluginRepository;
use App\Support\Plugins\PluginState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class PrepareDemo extends Command
{
    protected $signature = 'demo:prepare';

    protected $description = 'Demo pubblica: rende inutilizzabili le password note e crea l\'utente limitato';

    private const EXTRA = [
        'leads.create', 'leads.edit', 'projects.edit', 'tickets.create', 'tickets.update', 'tickets.reply',
    ];

    public function handle(PluginRepository $plugins, PluginState $state): int
    {
        if (! config('demo.enabled')) {
            $this->error('Serve DEMO_MODE=true.');

            return self::FAILURE;
        }

        // Prima dei permessi: il ruolo Demo riceve solo quelli delle app accese.
        if (config('demo.apps') !== []) {
            $unknown = array_diff(config('demo.apps'), $plugins->all()->keys()->all());

            if ($unknown !== []) {
                $this->error('App sconosciute in DEMO_APPS: '.implode(', ', $unknown));

                return self::FAILURE;
            }

            $state->save($plugins->withRequirements(config('demo.apps')));
        }

        User::query()->where('email', '!=', config('demo.email'))->get()
            ->each(fn (User $user) => $user->forceFill(['password' => Hash::make(Str::random(40))])->save());

        $role = Role::findOrCreate('Demo', 'web');
        $role->syncPermissions(array_values(array_filter(
            PermissionCatalog::allPermissionNames(),
            fn (string $name): bool => Str::endsWith($name, ['.view', '.view_all', '.use']) || in_array($name, self::EXTRA, true),
        )));

        $user = User::query()->firstOrNew(['email' => config('demo.email')]);
        $user->forceFill([
            'name' => 'Utente Demo',
            'password' => Hash::make(config('demo.password')),
            'role' => 'user',
            'email_verified_at' => now(),
        ])->save();
        $user->syncRoles([$role]);

        // Qualche intervento suo, così la home di chi prova non è vuota.
        WorkOrder::query()->whereKey(
            WorkOrder::query()->whereIn('status', ['scheduled', 'in_progress'])->orderByDesc('scheduled_start')->limit(4)->pluck('id')
        )->update(['technician_id' => $user->id, 'technician_name' => $user->name]);

        $this->info('Demo pronta: '.$user->email);

        return self::SUCCESS;
    }
}

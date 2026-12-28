<?php

namespace Modules\IspProvisioning\Services;

use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAssignment;
use Illuminate\Support\Str;
use RuntimeException;

class PppoeCredentialService
{
    /** @return array{username: string, password: string} */
    public function generate(CustomerSite $site): array
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $username = sprintf('zn-%d-%s', $site->id, Str::lower(Str::random(8)));

            if (! IpAssignment::query()->where('pppoe_username', $username)->exists()) {
                return [
                    'username' => $username,
                    'password' => Str::password(20, symbols: true),
                ];
            }
        }

        throw new RuntimeException('Impossibile generare uno username PPPoE univoco.');
    }

    /** @return array{username: string, password: string} */
    public function assign(IpAssignment $ipAssignment): array
    {
        $credentials = $this->generate($ipAssignment->site);

        $ipAssignment->update([
            'pppoe_username' => $credentials['username'],
            'pppoe_password' => $credentials['password'],
        ]);

        return $credentials;
    }

    /** @return array{username: string, password: string} */
    public function rotate(IpAssignment $ipAssignment): array
    {
        if ($ipAssignment->connection_type !== 'pppoe') {
            throw new RuntimeException('La rotazione credenziali è disponibile solo per assegnazioni PPPoE.');
        }

        $credentials = $this->generate($ipAssignment->site);

        $ipAssignment->update([
            'pppoe_username' => $credentials['username'],
            'pppoe_password' => $credentials['password'],
        ]);

        return $credentials;
    }

    public function hasUsableCredentials(?IpAssignment $ipAssignment): bool
    {
        return $ipAssignment !== null
            && $ipAssignment->connection_type === 'pppoe'
            && $ipAssignment->status === 'active'
            && filled($ipAssignment->pppoe_username)
            && filled($ipAssignment->pppoe_password);
    }
}

<?php

namespace App\Console\Commands;

use App\Models\CustomerFolderItem;
use App\Support\CustomerFolderManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('customer-folders:purge-trash {--days=30 : Giorni di conservazione nel cestino}')]
#[Description('Elimina definitivamente gli elementi nel cestino oltre il periodo di conservazione')]
class PurgeCustomerFolderTrash extends Command
{
    public function __construct(private readonly CustomerFolderManager $manager)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 3650],
        ]);

        if ($days === false) {
            $this->error('Il numero di giorni deve essere compreso tra 1 e 3650.');

            return self::FAILURE;
        }

        $expired = CustomerFolderItem::onlyTrashed()
            ->where('deleted_at', '<=', now()->subDays($days))
            ->orderBy('id')
            ->get();
        $expiredIds = $expired->pluck('id');
        $roots = $expired->filter(fn (CustomerFolderItem $item): bool => ! $expiredIds->contains($item->parent_id));

        foreach ($roots as $item) {
            $this->manager->forceDelete($item);
        }

        $this->info("Eliminati definitivamente {$roots->count()} elementi principali dal cestino.");

        return self::SUCCESS;
    }
}

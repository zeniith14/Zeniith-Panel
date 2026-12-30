<?php

namespace Modules\Manufacturing\Support;

use App\Contracts\QualityGate;
use App\Contracts\StockIssuer;
use App\Contracts\StockReceiver;
use App\Models\User;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\Production;
use RoundingMode;

/** Gli ordini di produzione: componenti calcolati dalla distinta, scarico e carico. */
final class Factory
{
    public function __construct(private readonly SequenceGenerator $sequences) {}

    public function create(Bom $bom, string $quantity, ?string $plannedOn): Production
    {
        return DB::transaction(function () use ($bom, $quantity, $plannedOn): Production {
            $order = Production::query()->create([
                'number' => $this->sequences->next('manufacturing'), 'bom_id' => $bom->id, 'catalog_item_id' => $bom->catalog_item_id,
                'quantity' => $quantity, 'planned_on' => $plannedOn, 'status' => 'draft',
            ]);
            // La distinta si copia: cambiarla dopo non tocca gli ordini già creati.
            foreach ($bom->lines as $line) {
                $needed = bcdiv(bcmul((string) $line->quantity, $quantity, 8), (string) $bom->quantity, 8);
                $order->lines()->create(['catalog_item_id' => $line->catalog_item_id, 'quantity' => bcround($needed, 4, RoundingMode::HalfAwayFromZero)]);
            }
            foreach ($bom->steps() as $name) {
                $order->steps()->create(['name' => mb_substr($name, 0, 200)]);
            }

            return $order;
        }, 3);
    }

    public function confirm(Production $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = $this->lock($order, 'draft');
            $locked->update(['status' => 'confirmed']);
            if (app()->bound(QualityGate::class)) {
                app(QualityGate::class)->open($locked->number, $locked->catalog_item_id);
            }
        }, 3);
    }

    /**
     * Scarica i componenti e carica il prodotto finito, tutto o niente. Il
     * costo del prodotto è la somma dei costi medi dei componenti.
     */
    public function produce(Production $order, ?int $warehouseId, User $user): void
    {
        DB::transaction(function () use ($order, $warehouseId, $user): void {
            $locked = $this->lock($order, 'confirmed');
            if ($locked->steps()->whereNull('done_at')->exists()) {
                throw new InvalidArgumentException('Ci sono lavorazioni ancora da fare.');
            }
            if (app()->bound(QualityGate::class) && ($reason = app(QualityGate::class)->blocking($locked->number)) !== null) {
                throw new InvalidArgumentException($reason);
            }
            if (app()->bound(StockIssuer::class) && app()->bound(StockReceiver::class)) {
                if ($warehouseId === null) {
                    throw new InvalidArgumentException('Scegli il magazzino.');
                }
                $issuer = app(StockIssuer::class);
                $cost = '0';
                foreach ($locked->lines as $line) {
                    $cost = bcadd($cost, bcmul($issuer->unitCost($line->catalog_item_id), (string) $line->quantity, 8), 8);
                    $issuer->issue($warehouseId, $line->catalog_item_id, (string) $line->quantity, $locked->number, $user);
                }
                app(StockReceiver::class)->receive($warehouseId, $locked->catalog_item_id, (string) $locked->quantity, bcdiv($cost, (string) $locked->quantity, 8), $locked->number, $user);
            }
            $locked->update(['status' => 'done', 'completed_at' => now()]);
        }, 3);
    }

    public function cancel(Production $order): void
    {
        DB::transaction(function () use ($order): void {
            $this->lock($order, 'draft', 'confirmed')->update(['status' => 'cancelled']);
        }, 3);
    }

    private function lock(Production $order, string ...$allowed): Production
    {
        $locked = Production::query()->lockForUpdate()->findOrFail($order->id);
        if (! in_array($locked->status, $allowed, true)) {
            throw new InvalidArgumentException('L’ordine è in uno stato che non lo permette.');
        }

        return $locked;
    }
}

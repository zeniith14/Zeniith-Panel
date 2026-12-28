<?php

namespace App\Actions;

use App\Models\Customer;
use App\Support\Plugins\PluginRepository;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;

/**
 * Cerca il cliente a cui appartiene il numero di telefono di chi chiama:
 * telefono del cliente, telefono/cellulare della scheda Danea e dei suoi
 * contatti. Il confronto ignora spazi, punteggiatura e il prefisso
 * internazionale italiano (+39 / 0039).
 */
class FindCustomerByPhone
{
    /** Sotto questa lunghezza non è un numero ("anonymous", cifre sparse): un interno di 3 cifre si cerca, ma solo con confronto esatto. */
    private const MIN_DIGITS = 3;

    public function __construct(private readonly PluginRepository $plugins) {}

    /**
     * @return array{status: 'found'|'ambiguous'|'none', customers: list<Customer>}
     */
    public function __invoke(string $phone): array
    {
        $needle = self::normalize($phone);
        if (strlen($needle) < self::MIN_DIGITS) {
            return ['status' => 'none', 'customers' => []];
        }

        $matchingIds = [];
        foreach ($this->numbersByCustomer() as $customerId => $numbers) {
            foreach ($numbers as $number) {
                if (self::normalize($number) === $needle) {
                    $matchingIds[$customerId] = $customerId;
                    break;
                }
            }
        }

        if ($matchingIds === []) {
            return ['status' => 'none', 'customers' => []];
        }

        $customers = Customer::query()->with('sites')->whereKey(array_keys($matchingIds))->orderBy('name')->get();

        return [
            'status' => $customers->count() === 1 ? 'found' : 'ambiguous',
            'customers' => $customers->all(),
        ];
    }

    /** Solo le cifre, senza prefisso internazionale italiano. */
    public static function normalize(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        // Un cellulare italiano ha al massimo 10 cifre: oltre, l'inizio "39" è il prefisso.
        if (str_starts_with($digits, '39') && strlen($digits) > 10) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /** @return array<int, list<string>> Numeri di ogni cliente attivo, per id cliente. */
    private function numbersByCustomer(): array
    {
        $numbers = [];

        Customer::query()->whereNull('danea_excluded_at')->get(['id', 'phone'])
            ->each(function (Customer $customer) use (&$numbers): void {
                $numbers[$customer->id] = $this->split((string) $customer->phone);
            });

        // Dati Danea solo se il plugin danea-sync è attivo: senza,
        // la ricerca resta comunque funzionante sui soli dati del core.
        if ($this->plugins->isEnabled('panel/danea-sync')) {
            DaneaCustomerProfile::query()->whereNotNull('customer_id')->get(['customer_id', 'phone', 'mobile'])
                ->each(function (DaneaCustomerProfile $profile) use (&$numbers): void {
                    if (isset($numbers[$profile->customer_id])) {
                        array_push($numbers[$profile->customer_id], ...$this->split((string) $profile->phone), ...$this->split((string) $profile->mobile));
                    }
                });
        }

        if ($this->plugins->isEnabled('panel/danea-sync')) {
            DaneaCustomerContact::query()->get(['customer_id', 'phone', 'mobile'])
                ->each(function (DaneaCustomerContact $contact) use (&$numbers): void {
                    if (isset($numbers[$contact->customer_id])) {
                        array_push($numbers[$contact->customer_id], ...$this->split((string) $contact->phone), ...$this->split((string) $contact->mobile));
                    }
                });
        }

        return $numbers;
    }

    /**
     * Un campo può contenere più numeri ("081 123456 / 333 1234567").
     *
     * @return list<string>
     */
    private function split(string $field): array
    {
        return array_values(array_filter(
            preg_split('/[\/;,|]+/', $field) ?: [],
            fn (string $part): bool => trim($part) !== '',
        ));
    }
}

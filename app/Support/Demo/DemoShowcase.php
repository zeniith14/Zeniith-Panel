<?php

namespace App\Support\Demo;

use App\Contracts\InvoiceDrafter;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\QuoteGenerationRequest;
use App\Support\Plugins\PluginRepository;
use App\Support\Sales\LineBuilder;
use App\Support\Sequences\SequenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Dati inventati per la demo. Ogni sezione si carica una volta sola (segnata in
 * external_identifiers) e solo se il suo modulo è acceso. Le classi dei plugin
 * sono nominate per stringa e usate soltanto dentro la sezione del plugin.
 */
final class DemoShowcase
{
    private const CITIES = [
        ['Bari', 'BA', '70121', 41.1171, 16.8719],
        ['Lecce', 'LE', '73100', 40.3515, 18.1750],
        ['Napoli', 'NA', '80121', 40.8518, 14.2681],
        ['Roma', 'RM', '00184', 41.9028, 12.4964],
        ['Firenze', 'FI', '50122', 43.7696, 11.2558],
        ['Bologna', 'BO', '40121', 44.4949, 11.3426],
        ['Milano', 'MI', '20121', 45.4642, 9.1900],
        ['Torino', 'TO', '10121', 45.0703, 7.6869],
        ['Verona', 'VR', '37121', 45.4384, 10.9916],
        ['Padova', 'PD', '35121', 45.4064, 11.8768],
        ['Pescara', 'PE', '65121', 42.4618, 14.2161],
        ['Potenza', 'PZ', '85100', 40.6404, 15.8056],
    ];

    private const STREETS = ['Via dei Gelsi', 'Via delle Acacie', 'Via del Faro', 'Via dei Mulini', 'Piazza della Fontana', 'Viale dei Tigli', 'Via delle Ginestre', 'Via del Vecchio Forno', 'Corso delle Magnolie', 'Via dell\'Orologio'];

    private const BUSINESSES = ['Panificio', 'Studio Tecnico', 'Officina', 'Agriturismo', 'Farmacia', 'Cartoleria', 'Ristorante', 'Autocarrozzeria', 'Poliambulatorio', 'Falegnameria', 'Hotel', 'Palestra', 'Vivaio', 'Tipografia', 'Cantina'];

    private const NICKNAMES = ['Il Girasole', 'Belvedere', 'La Quercia', 'Stella Marina', 'Il Ciliegio', 'Orizzonte', 'La Bussola', 'Tre Ponti', 'Il Melograno', 'Aurora', 'La Lanterna', 'Colle Verde', 'Il Veliero', 'Mimosa', 'La Sorgente'];

    private const FIRST_NAMES = ['Marco', 'Giulia', 'Luca', 'Sara', 'Andrea', 'Chiara', 'Matteo', 'Elena', 'Davide', 'Francesca', 'Simone', 'Martina', 'Paolo', 'Anna', 'Stefano', 'Laura'];

    private const LAST_NAMES = ['Ferraro', 'Bianco', 'Greco', 'Marino', 'Rizzo', 'Lombardi', 'Moretti', 'Barbieri', 'Fontana', 'Santoro', 'Mariani', 'Rinaldi', 'Caruso', 'Ferrara', 'Galli', 'Vitale'];

    private const JOBS = [
        ['Installazione FTTH', 'Posa del cavo, montaggio della borchia ottica e configurazione del router.'],
        ['Sopralluogo tecnico', 'Verifica della copertura e del percorso cavi prima del preventivo.'],
        ['Sostituzione router', 'Router difettoso: portare il ricambio e riconfigurare il Wi-Fi.'],
        ['Manutenzione antenna FWA', 'Segnale debole: riallineare l\'antenna e controllare i connettori.'],
        ['Guasto linea', 'Il cliente segnala disconnessioni frequenti.'],
        ['Attivazione linea VoIP', 'Configurare due interni e il centralino.'],
        ['Cablaggio ufficio', 'Stendere i cavi di rete e montare l\'armadio.'],
        ['Potenziamento Wi-Fi', 'Aggiungere due access point nelle sale interne.'],
    ];

    /** @var Collection<int, User> */
    private Collection $staff;

    /** @var Collection<int, User> */
    private Collection $technicians;

    /** @var Collection<int, Customer> */
    private Collection $customers;

    /** @var Collection<int, CustomerSite> */
    private Collection $sites;

    /** @var Collection<int, CatalogItem> */
    private Collection $products;

    /** @var array<string, list<string>> */
    private array $columns = [];

    private User $demo;

    public function __construct(
        private readonly PluginRepository $plugins,
        private readonly SequenceGenerator $sequences,
    ) {}

    /** @return list<string> le sezioni caricate adesso. */
    public function run(): array
    {
        mt_srand(2026);
        $loaded = [];

        // plugin => sezione; null = core. L'ordine conta: ogni sezione usa le precedenti.
        $sections = [
            'people' => null, 'catalog' => null, 'customers' => null, 'workOrders' => null, 'sales' => null,
            'network' => 'isp-network', 'services' => 'isp-provisioning', 'leads' => 'crm-pipeline', 'tickets' => 'helpdesk',
            'invoices' => 'billing', 'subscriptions' => 'subscriptions', 'orders' => 'sales', 'warehouse' => 'warehouse',
            'purchasing' => 'purchasing', 'projects' => 'projects', 'calendar' => 'calendar', 'appointments' => 'appointments',
            'planning' => 'planning', 'todo' => 'todo', 'approvals' => 'approvals', 'attendance' => 'attendance', 'hr' => 'hr',
            'talent' => 'talent', 'recruitment' => 'recruitment', 'events' => 'events', 'courses' => 'elearning', 'lunch' => 'lunch',
            'fleet' => 'fleet', 'maintenance' => 'maintenance', 'manufacturing' => 'manufacturing', 'quality' => 'quality',
            'repairs' => 'repairs', 'rental' => 'rental', 'pos' => 'pos', 'shop' => 'shop', 'signatures' => 'signatures',
            'knowledge' => 'knowledge', 'forum' => 'forum', 'livechat' => 'livechat', 'website' => 'website',
            'marketing' => 'marketing', 'surveys' => 'surveys', 'communications' => 'communications', 'accounting' => 'accounting',
        ];

        $this->demo = User::query()->where('email', config('demo.email'))->firstOrFail();

        foreach (array_keys($sections) as $position => $section) {
            $plugin = $sections[$section];

            if ($plugin !== null && ! $this->plugins->isEnabled('panel/'.$plugin)) {
                continue;
            }

            $marker = ['provider' => 'demo', 'entity_type' => 'demo-showcase', 'external_code' => $section];

            if (! DB::table('external_identifiers')->where($marker)->exists()) {
                DB::transaction(function () use ($section, $marker, $position): void {
                    $this->load();
                    $this->{$section}();
                    $this->put('external_identifiers', $marker + ['entity_id' => $position + 1]);
                });
                $loaded[] = $section;
            }
        }

        return $loaded;
    }

    private function load(): void
    {
        $this->staff = User::query()->where('email', 'like', 'staff%@example.com')->orderBy('id')->get();
        $this->technicians = User::query()->where('email', 'like', 'tecnico%@example.com')->orderBy('id')->get();
        $this->customers = Customer::query()->orderBy('id')->get();
        $this->sites = CustomerSite::query()->whereNotNull('lat')->orderBy('id')->get();
        $this->products = CatalogItem::query()->where('sku', 'like', 'DEMO-P%')->orderBy('id')->get();
    }

    // ----- Core -------------------------------------------------------------

    private function people(): void
    {
        $password = fn (): string => Hash::make(Str::random(40));

        foreach (['tecnico' => ['Tecnico', 6], 'staff' => ['Venditore', 6]] as $prefix => [$roleName, $count]) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            foreach (range(1, $count) as $n) {
                $user = User::query()->firstOrNew(['email' => "{$prefix}{$n}@example.com"]);
                $user->forceFill([
                    'name' => self::FIRST_NAMES[($n * ($prefix === 'staff' ? 3 : 5)) % 16].' '.self::LAST_NAMES[($n * 7 + strlen($prefix)) % 16],
                    'password' => $password(), 'role' => 'user', 'email_verified_at' => now(),
                ])->save();

                if ($role !== null) {
                    $user->syncRoles([$role]);
                }
            }
        }

        foreach (['Squadra Nord', 'Squadra Sud'] as $i => $name) {
            if (DB::table('teams')->where('name', $name)->exists()) {
                continue;
            }

            $members = User::query()->where('email', 'like', 'tecnico%@example.com')->orderBy('id')->get()->slice($i * 3, 3);
            $team = $this->put('teams', ['name' => $name, 'leader_id' => $members->first()?->id]);
            $members->each(fn (User $user) => $this->put('team_user', ['team_id' => $team, 'user_id' => $user->id]));
        }
    }

    private function catalog(): void
    {
        $rate = TaxRate::default() ?? TaxRate::query()->create(['name' => 'IVA 22%', 'rate' => 22, 'is_default' => true, 'is_active' => true]);

        $items = [
            ['P01', 'product', 'Router Wi-Fi 6', 89], ['P02', 'product', 'ONT fibra', 62], ['P03', 'product', 'Antenna FWA 5 GHz', 110],
            ['P04', 'product', 'Switch 8 porte', 38], ['P05', 'product', 'Access point da soffitto', 95], ['P06', 'product', 'Cavo di rete cat.6 (100 m)', 45],
            ['P07', 'product', 'Armadio rack 9U', 130], ['P08', 'product', 'Telefono VoIP da scrivania', 54],
            ['S01', 'service', 'Installazione standard', 99], ['S02', 'service', 'Ora di assistenza tecnica', 45], ['S03', 'service', 'Sopralluogo', 35],
            ['A01', 'subscription', 'Canone fibra 1000 Mega', 29.90], ['A02', 'subscription', 'Canone FWA 100 Mega', 24.90], ['A03', 'subscription', 'Assistenza annuale', 180],
        ];

        foreach ($items as [$sku, $type, $name, $price]) {
            CatalogItem::query()->firstOrCreate(['sku' => 'DEMO-'.$sku], [
                'type' => $type, 'name' => $name, 'unit' => 'pz', 'base_price' => $price, 'tax_rate_id' => $rate->id, 'is_active' => true,
            ]);
        }

        foreach ([['Casa 1000', 'ftth', 1000, 300, 29.90], ['Azienda 2500', 'ftth', 2500, 1000, 69.90], ['FWA 100', 'fwa', 100, 30, 24.90], ['Ufficio VoIP', 'voip', null, null, 14.90]] as [$name, $type, $down, $up, $price]) {
            if (! DB::table('service_plans')->where('name', $name)->exists()) {
                $this->put('service_plans', ['name' => $name, 'service_type' => $type, 'bandwidth_down_mbps' => $down, 'bandwidth_up_mbps' => $up, 'monthly_price' => $price, 'is_active' => true]);
            }
        }
    }

    private function customers(): void
    {
        $n = 0;

        foreach (range(1, 72) as $i) {
            $private = $i % 3 === 0;
            $person = self::FIRST_NAMES[$i % 16].' '.self::LAST_NAMES[($i * 5 + intdiv($i, 16)) % 16];
            $name = $private ? $person : self::BUSINESSES[$i % 15].' '.self::NICKNAMES[($i + intdiv($i, 15) * 4) % 15];

            $customer = Customer::query()->create([
                'name' => $name,
                'email' => Str::slug($name, '.').".{$i}@example.com",
                'phone' => sprintf('000 55%05d', 1000 + $i),
                'vat_number' => $private ? null : sprintf('999%08d', $i),
                'status' => $i % 19 === 0 ? 'suspended' : ($i % 29 === 0 ? 'archived' : 'active'),
            ]);
            $this->backdate('customers', $customer->id, $this->ago(10, 700));

            foreach (range(1, $i % 9 === 0 ? 2 : 1) as $s) {
                [$city, $province, $cap, $lat, $lng] = self::CITIES[($i + $s - 1) % count(self::CITIES)];
                $n++;

                CustomerSite::query()->create([
                    'customer_id' => $customer->id,
                    'name' => $s === 1 ? 'Sede principale' : 'Magazzino',
                    'site_type' => 'operational',
                    'address' => self::STREETS[$n % 10].' '.mt_rand(1, 140),
                    'city' => $city, 'province' => $province, 'postal_code' => $cap, 'country' => 'IT',
                    'lat' => round($lat + mt_rand(-350, 350) / 10000, 7),
                    'lng' => round($lng + mt_rand(-350, 350) / 10000, 7),
                    // "manual": il geocodificatore non deve spostare punti inventati.
                    'position_source' => 'manual',
                    'status' => $customer->status === 'active' ? ($i % 11 === 0 ? 'pending' : 'active') : 'suspended',
                ]);
            }
        }
    }

    private function workOrders(): void
    {
        $template = $this->put('work_order_operation_templates', [
            'name' => 'Attivazione connessione', 'description' => 'Controlli da fare a fine intervento.',
            'physical_tests' => json_encode(['Fissaggio e cablaggio', 'Alimentazione']),
            'functional_tests' => json_encode(['Velocità misurata', 'Copertura Wi-Fi']),
            'requires_customer_confirmation' => true, 'is_active' => true,
        ]);
        foreach (['Cavo ottico', 'Borchia', 'Router', 'Fascette e tasselli'] as $position => $material) {
            $this->put('work_order_operation_materials', ['work_order_operation_template_id' => $template, 'name' => $material, 'quantity' => '1', 'is_required' => true, 'position' => $position]);
        }

        // Oggi: interventi in corso e da fare, così mappa e agenda sono vive.
        $days = array_merge(array_fill(0, 14, 0), range(-45, -1), range(-30, -1), range(1, 30), range(1, 14));

        foreach ($days as $i => $day) {
            [$title, $description] = self::JOBS[$i % count(self::JOBS)];
            $site = $this->sites[($i * 7) % $this->sites->count()];
            $technician = $this->technicians[$i % $this->technicians->count()];
            $start = today()->addDays($day)->setTime(8 + $i % 9, [0, 30][$i % 2]);
            $end = $start->copy()->addMinutes([60, 90, 120, 180][$i % 4]);

            $status = match (true) {
                $day === 0 => ['in_progress', 'in_progress', 'scheduled'][$i % 3],
                $day < 0 => $i % 8 === 0 ? 'cancelled' : 'completed',
                default => 'scheduled',
            };
            $field = match ($status) {
                'completed' => 'completed',
                'cancelled' => 'rescheduled',
                'in_progress' => ['working', 'paused', 'working'][$i % 3],
                default => $day === 0 ? ['assigned', 'departed', 'arrived'][$i % 3] : 'assigned',
            };
            $started = in_array($status, ['completed', 'in_progress'], true);

            $order = WorkOrder::query()->create([
                'customer_site_id' => $site->id,
                'work_order_operation_template_id' => $i % 3 === 0 ? $template : null,
                'title' => $title, 'description' => $description,
                'scheduled_start' => $start, 'scheduled_end' => $end,
                'status' => $status, 'field_status' => $field,
                'priority' => ['medium', 'low', 'high', 'medium', 'urgent'][$i % 5],
                'technician_id' => $technician->id, 'technician_name' => $technician->name,
                'assigned_by_id' => $this->demo->id,
                'taken_over_at' => $started ? $start->copy()->subMinutes(45) : null,
                'departed_at' => $started ? $start->copy()->subMinutes(30) : null,
                'arrived_at' => $started ? $start : null,
                'operation_started_at' => $started ? $start->copy()->addMinutes(5) : null,
                'paused_at' => $field === 'paused' ? $start->copy()->addMinutes(40) : null,
                'operation_closed_at' => $status === 'completed' ? $end : null,
            ]);

            $this->put('work_order_logs', ['work_order_id' => $order->id, 'user_id' => $this->demo->id, 'action' => 'created']);

            if ($i % 2 === 0) {
                $this->put('work_order_notes', ['work_order_id' => $order->id, 'user_id' => $technician->id, 'body' => ['Citofonare al secondo nome. Portare la scala.', 'Il cliente preferisce essere chiamato mezz\'ora prima.', 'Verificato il segnale: valori nella norma.'][$i % 3]]);
            }

            if (! $started) {
                continue;
            }

            foreach (['taken_over' => -45, 'departed' => -30, 'arrived' => 0, 'started' => 5] as $type => $minutes) {
                $this->put('work_order_field_events', ['work_order_id' => $order->id, 'user_id' => $technician->id, 'type' => $type, 'occurred_at' => $start->copy()->addMinutes($minutes)]);
            }

            $seconds = $status === 'completed' ? (int) $start->diffInSeconds($end) : 2400;
            $this->put('work_order_time_entries', [
                'work_order_id' => $order->id, 'user_id' => $technician->id, 'started_at' => $start,
                'ended_at' => $start->copy()->addSeconds($seconds), 'seconds' => $seconds, 'source' => 'timer',
            ]);

            if ($status === 'completed') {
                $this->put('work_order_field_events', ['work_order_id' => $order->id, 'user_id' => $technician->id, 'type' => 'completed', 'occurred_at' => $end]);
                $this->put('intervention_reports', [
                    'work_order_id' => $order->id,
                    'summary' => $title.' completato. Collaudo eseguito con il cliente presente.',
                    'details' => json_encode([['label' => 'Velocità in download', 'value' => (300 + $i * 7).' Mbps'], ['label' => 'Materiale usato', 'value' => 'Router, cavo di rete']]),
                    'technician_signature' => $technician->name,
                    'customer_signature' => $site->customer?->name,
                    'status' => 'completed', 'completed_at' => $end,
                ]);
            }
        }

        // Gli avvisi sulla linea hanno senso solo con i moduli ISP.
        $alerts = $this->plugins->isEnabled('panel/isp-network') || $this->plugins->isEnabled('panel/isp-provisioning')
            ? [['critical', 'Cliente senza connessione'], ['warning', 'Segnale radio sotto soglia'], ['warning', 'Disconnessioni ripetute']]
            : [];

        foreach ($alerts as $k => [$severity, $title]) {
            foreach (range(0, 2) as $j) {
                $this->put('system_alerts', [
                    'customer_id' => $this->customers[($k * 13 + $j * 5 + 2) % $this->customers->count()]->id,
                    'severity' => $severity, 'title' => $title, 'message' => $title.': rilevato dal controllo automatico.',
                    'status' => 'open', 'detected_at' => now()->subHours(mt_rand(1, 30)),
                ]);
            }
        }

        foreach (['Richiamare per conferma appuntamento', 'Inviare il preventivo aggiornato', 'Controllare il pagamento', 'Fissare il sopralluogo'] as $k => $summary) {
            foreach (range(0, 4) as $j) {
                $this->put('record_activities', [
                    'subject_type' => Customer::class, 'subject_id' => $this->customers[$k * 9 + $j]->id,
                    'type' => ['call', 'email', 'todo', 'meeting'][$k], 'summary' => $summary,
                    'due_date' => today()->addDays($j - 2)->toDateString(),
                    'assigned_to_id' => $this->demo->id, 'created_by_id' => $this->staff[$j % 6]->id,
                ]);
            }
        }
    }

    /** Preventivi e ordini veri, con il loro PDF, dal generatore del pannello. */
    private function sales(): void
    {
        $template = DocumentTemplate::query()->firstOrCreate(['slug' => 'demo-offerta'], [
            'name' => 'Offerta connettività', 'contract_type' => 'connectivity', 'is_active' => true,
            'body' => '<h1>Offerta</h1><p>Proposta per la fornitura di connettività, apparati e installazione. Validità 30 giorni.</p>',
        ]);
        $items = CatalogItem::query()->where('sku', 'like', 'DEMO-%')->orderBy('id')->get();
        $generator = app(QuoteGeneratorService::class);

        foreach (range(0, 23) as $i) {
            $site = $this->sites[($i * 3 + 1) % $this->sites->count()];
            $operator = $i % 2 === 0 ? $this->demo : $this->staff[$i % 6];

            $version = $generator->generate(new QuoteGenerationRequest($template, $site, $operator, lines: [
                ['catalog_item_id' => $items[$i % 8]->id, 'quantity' => 1 + $i % 4],
                ['catalog_item_id' => $items[8 + $i % 3]->id, 'quantity' => 1],
            ]));
            $this->backdate('documents', $version->document_id, $this->ago(1, 90));

            if ($i % 3 === 0) {
                $generator->convertToOrder($version->document, $operator);
            }
        }

        foreach (['Contratti', 'Schemi di rete', 'Manuali interni'] as $name) {
            $this->put('document_folders', ['name' => $name]);
        }
    }

    // ----- Plugin -----------------------------------------------------------

    private function network(): void
    {
        $pops = [];

        foreach ([0, 2, 3, 6] as $k => $c) {
            [$city, $province, , $lat, $lng] = self::CITIES[$c];
            $pop = $this->put('infra_pops', [
                'name' => "POP {$city}", 'slug' => 'demo-pop-'.Str::slug($city), 'address' => 'Via dei Ripetitori '.($k + 1), 'city' => $city, 'province' => $province, 'country' => 'IT',
                'latitude' => $lat + 0.02, 'longitude' => $lng - 0.02, 'status' => $k === 3 ? 'maintenance' : 'active',
            ]);
            $rack = $this->put('infra_racks', ['infra_pop_id' => $pop, 'name' => 'Rack A', 'code' => "RK-{$province}-1", 'rack_units' => 42, 'status' => 'active']);
            $nodes = [];

            foreach (['router' => 'Router di bordo', 'olt' => 'OLT', 'switch' => 'Switch di aggregazione'] as $type => $label) {
                $nodes[] = $node = $this->put('infra_nodes', [
                    'name' => "{$label} {$province}", 'slug' => "demo-{$type}-".Str::lower($province), 'node_type' => $type, 'infra_pop_id' => $pop, 'infra_rack_id' => $rack,
                    'vendor' => 'Generico', 'model' => 'DM-'.(100 + $k), 'management_ip' => "10.{$k}.0.".(count($nodes) + 2), 'status' => 'active',
                ]);
                foreach (range(1, 4) as $port) {
                    $this->put('infra_node_ports', ['infra_node_id' => $node, 'name' => "eth{$port}", 'port_type' => 'ethernet', 'status' => $port < 3 ? 'used' : 'available', 'speed' => '10G']);
                }
            }

            foreach ([[0, 2], [2, 1]] as [$a, $b]) {
                $this->put('infra_links', ['source_node_id' => $nodes[$a], 'target_node_id' => $nodes[$b], 'link_type' => 'fiber', 'status' => 'active', 'capacity' => '10 Gbps']);
            }

            $this->put('infra_uplinks', ['name' => "Transito {$city}", 'source_pop_id' => $pop, 'source_node_id' => $nodes[0], 'medium' => 'fiber', 'capacity_mbps' => 10000, 'provider' => 'Carrier di esempio', 'status' => 'active']);
            $nas = $this->put('network_access_servers', ['infra_pop_id' => $pop, 'code' => "BRAS-{$province}", 'name' => "BRAS {$city}", 'management_ip' => "10.{$k}.0.1", 'status' => 'active', 'device_type' => 'mikrotik']);
            $this->put('network_bras_management_ips', ['network_access_server_id' => $nas, 'label' => 'Principale', 'management_ip' => "10.{$k}.0.1", 'is_primary' => true]);
            $pops[] = $nas;
        }

        // Indirizzi riservati alla documentazione (RFC 5737): non sono di nessuno.
        foreach (['203.0.113' => ['Blocco clienti', 'public'], '198.51.100' => ['Blocco aziende', 'public']] as $prefix => [$name, $type]) {
            $block = $this->put('ip_blocks', ['name' => $name, 'cidr' => "{$prefix}.0/24", 'type' => $type, 'status' => 'active']);
            $subnet = $this->put('ip_subnets', ['ip_block_id' => $block, 'subnet_kind' => 'operational', 'network_access_server_id' => $pops[0], 'cidr' => "{$prefix}.0/26", 'gateway' => "{$prefix}.1", 'status' => 'free']);

            foreach (range(2, 40) as $host) {
                $assigned = $host % 3 === 0;
                $address = $this->put('ip_addresses', ['ip_subnet_id' => $subnet, 'address' => "{$prefix}.{$host}", 'type' => 'customer', 'status' => $assigned ? 'assigned' : 'free']);

                if ($assigned) {
                    $this->put('ip_assignments', ['customer_site_id' => $this->sites[($host + strlen($prefix)) % $this->sites->count()]->id, 'ip_address_id' => $address, 'connection_type' => 'static_ip', 'status' => 'active', 'assigned_at' => $this->ago(20, 400)]);
                }
            }
        }
    }

    private function services(): void
    {
        $plans = DB::table('service_plans')->where('is_active', true)->orderBy('id')->get()->values();
        $profiles = [];

        foreach ([['Marca Demo', 'Router AX', 'router'], ['Marca Demo', 'ONT G', 'ont'], ['Marca Demo', 'Antenna 5G', 'antenna']] as [$brand, $model, $category]) {
            $profiles[] = $this->put('asset_profiles', ['brand' => $brand, 'model' => $model, 'category' => $category]);
        }

        foreach ($this->sites as $i => $site) {
            $plan = $plans[$i % $plans->count()];
            $status = $site->status === 'active' ? ($i % 17 === 0 ? 'provisioning' : 'active') : ($site->status === 'suspended' ? 'suspended' : 'pending');
            $asset = $this->put('assets', ['asset_profile_id' => $profiles[$i % 3], 'serial_number' => sprintf('DEMO-%06d', $i + 1), 'mac_address' => sprintf('02:00:00:00:%02X:%02X', intdiv($i, 256), $i % 256), 'status' => 'deployed', 'purchased_at' => $this->ago(100, 700)->toDateString()]);
            $installed = $this->put('asset_assignments', ['asset_id' => $asset, 'customer_site_id' => $site->id, 'assigned_at' => $this->ago(10, 300)]);
            $this->put('site_assignments', [
                'customer_site_id' => $site->id, 'service_plan_id' => $plan->id, 'asset_assignment_id' => $installed,
                'ip_assignment_id' => Schema::hasTable('ip_assignments') ? DB::table('ip_assignments')->where('customer_site_id', $site->id)->value('id') : null,
                'service_type' => $plan->service_type, 'label' => $plan->name, 'status' => $status,
                'activated_at' => $status === 'active' ? $this->ago(10, 300) : null, 'created_by_id' => $this->demo->id,
            ]);
        }

        foreach (range(1, 8) as $n) {
            $this->put('assets', ['asset_profile_id' => $profiles[$n % 3], 'serial_number' => sprintf('DEMO-S%05d', $n), 'status' => $n === 8 ? 'maintenance' : 'in_stock', 'purchased_at' => $this->ago(5, 60)->toDateString()]);
        }
    }

    private function leads(): void
    {
        $owners = [$this->demo, ...$this->staff->all()];
        $stages = ['new', 'new', 'qualified', 'qualified', 'proposal', 'proposal', 'won', 'lost'];

        foreach (range(0, 47) as $i) {
            $stage = $stages[$i % 8];
            $contact = self::FIRST_NAMES[($i + 3) % 16].' '.self::LAST_NAMES[($i * 3 + 1) % 16];
            $lead = $this->put('leads', [
                'company_name' => self::BUSINESSES[($i + 7) % 15].' '.self::NICKNAMES[($i * 2 + 1) % 15],
                'contact_name' => $contact, 'email' => Str::slug($contact, '.').".lead{$i}@example.com", 'phone' => sprintf('000 55%05d', 4000 + $i),
                'source' => ['Sito web', 'Passaparola', 'Fiera', 'Telefonata', 'Campagna email'][$i % 5],
                'stage' => $stage, 'stage_changed_at' => $this->ago(0, 20), 'estimated_value' => mt_rand(3, 90) * 100,
                'expected_close_date' => today()->addDays(mt_rand(-5, 60))->toDateString(),
                'notes' => 'Interessato a connettività e assistenza per la sede.',
                'lost_reason' => $stage === 'lost' ? 'Prezzo troppo alto' : null,
                'owner_id' => $owners[$i % count($owners)]->id, 'priority' => $i % 4,
                'created_at' => $this->ago(1, 80),
            ]);

            foreach (['Prima telefonata: vuole un preventivo.', 'Inviata la proposta per email.'] as $k => $content) {
                $this->put('lead_activities', ['lead_id' => $lead, 'type' => 'note', 'content' => $content, 'created_by' => $owners[$i % count($owners)]->id, 'created_at' => $this->ago(0, 30 - $k)]);
            }
        }
    }

    private function tickets(): void
    {
        $team = DB::table('helpdesk_teams')->orderBy('id')->value('id');
        $stages = DB::table('helpdesk_stages')->orderBy('position')->get()->values();
        $types = DB::table('helpdesk_ticket_types')->pluck('id')->values();
        $agents = [$this->demo, ...$this->staff->take(3)->all()];
        $titles = ['Internet lento la sera', 'Non riesco a collegare la stampante', 'Telefono senza linea', 'Richiesta cambio password Wi-Fi', 'Fattura non ricevuta', 'Router riavviato più volte', 'Richiesta IP statico', 'Segnale debole al piano superiore'];

        foreach ($agents as $agent) {
            $this->put('helpdesk_team_user', ['helpdesk_team_id' => $team, 'user_id' => $agent->id]);
        }

        foreach (range(0, 44) as $i) {
            $site = $this->sites[($i * 5 + 3) % $this->sites->count()];
            $stage = $stages[$i % $stages->count()];
            $done = in_array($stage->category, ['done', 'cancelled'], true);
            // Aperti da poco e quasi tutti nei tempi; i chiusi vanno più indietro.
            $opened = $done ? $this->ago(3, 40) : $this->ago(0, 5);
            $agent = $agents[$i % count($agents)];
            $due = match (true) {
                $done => $opened->copy()->addDays(3),
                $i % 11 === 0 => now()->subHours(5),
                default => now()->addDays(1 + $i % 6),
            };
            $answered = $opened->copy()->addHour()->min(now());
            $ticket = $this->put('helpdesk_tickets', [
                'number' => $this->sequences->next('ticket'), 'title' => $titles[$i % 8], 'description' => $titles[$i % 8].'. Il problema si presenta da qualche giorno.',
                'channel' => ['panel', 'phone', 'email'][$i % 3], 'customer_id' => $site->customer_id, 'customer_site_id' => $site->id,
                'team_id' => $team, 'stage_id' => $stage->id, 'type_id' => $types->isEmpty() ? null : $types[$i % $types->count()],
                'assignee_id' => $i % 7 === 0 ? null : $agent->id, 'created_by_id' => $this->demo->id,
                'priority' => ['medium', 'low', 'high', 'medium', 'urgent'][$i % 5],
                'stage_changed_at' => $opened, 'first_responded_at' => $answered,
                'resolved_at' => $done ? $opened->copy()->addHours(20) : null,
                'resolution_due_at' => $due,
                'rating' => $done && $i % 2 === 0 ? 3 : null,
                'created_at' => $opened, 'updated_at' => $opened,
            ]);

            $this->put('helpdesk_messages', ['ticket_id' => $ticket, 'kind' => 'customer', 'body' => 'Buongiorno, potete aiutarmi? Grazie.', 'created_at' => $opened]);
            $this->put('helpdesk_messages', ['ticket_id' => $ticket, 'user_id' => $agent->id, 'kind' => 'reply', 'body' => 'Buongiorno, stiamo controllando la linea: la aggiorniamo entro oggi.', 'minutes' => 10, 'created_at' => $answered]);
        }
    }

    private function invoices(): void
    {
        if (! DB::table('billing_settings')->exists()) {
            $this->put('billing_settings', [
                'company_name' => 'Rete Esempio S.r.l.', 'vat_number' => '99900000000', 'address' => 'Via dell\'Esempio 1', 'postal_code' => '70121', 'city' => 'Bari', 'province' => 'BA',
                'country' => 'IT', 'email' => 'amministrazione@example.com', 'phone' => '000 5500000', 'bank_name' => 'Banca di Esempio',
            ]);
        }

        $drafter = app(InvoiceDrafter::class);
        $items = CatalogItem::query()->where('sku', 'like', 'DEMO-%')->orderBy('id')->get();

        // Dalla più vecchia alla più recente: i numeri seguono le date.
        foreach (range(0, 59) as $i) {
            $customer = $this->customers[($i * 7 + 1) % $this->customers->count()];
            $date = today()->subDays((59 - $i) * 3)->setTime(10, 0);
            $issue = $i < 55;
            $totals = app(LineBuilder::class)->build([
                ['catalog_item_id' => $items[11 + $i % 2]->id, 'quantity' => 1],
                ['catalog_item_id' => $items[$i % 11]->id, 'quantity' => 1 + $i % 2],
            ], $customer);
            $id = $drafter->draft($customer, 'Canone e materiali', $totals, $date->copy()->addDays(30), $issue);

            $values = ['created_at' => $date, 'updated_at' => $date];

            if ($issue) {
                $values['issued_at'] = $date;

                if ($i % 4 !== 3 && $i < 48) {
                    $paid = $date->copy()->addDays(8 + $i % 20)->min(today());
                    $this->put('invoice_payments', ['invoice_id' => $id, 'amount' => $totals->gross, 'paid_at' => $paid->toDateString(), 'method' => 'Bonifico']);
                    $values += ['status' => 'paid', 'paid_at' => $paid];
                }
            }

            DB::table('invoices')->where('id', $id)->update($values);
        }
    }

    private function subscriptions(): void
    {
        $item = [['Fibra 1000', 29.90, 'monthly'], ['FWA 100', 24.90, 'monthly'], ['Assistenza annuale', 180, 'yearly'], ['Centralino VoIP', 44.70, 'quarterly']];

        foreach (range(0, 39) as $i) {
            [$name, $net, $period] = $item[$i % 4];
            $months = ['monthly' => 1, 'quarterly' => 3, 'yearly' => 12][$period];
            $next = today()->addDays($i % 28 + 1);
            $start = $next->copy()->subMonthsNoOverflow($months * 3);
            $site = $this->sites[($i * 2) % $this->sites->count()];
            $id = $this->put('subscriptions', [
                'number' => $this->sequences->next('subscription'), 'customer_id' => $site->customer_id, 'customer_site_id' => $site->id,
                'name' => $name, 'status' => $i % 13 === 12 ? 'paused' : ($i % 17 === 16 ? 'cancelled' : 'active'), 'period' => $period,
                'start_date' => $start->toDateString(), 'next_billing_date' => $next->toDateString(), 'billing_anchor_day' => $next->day,
                'auto_renew' => true, 'created_by' => $this->demo->id,
            ]);

            // Le righe che verranno fatturate al prossimo rinnovo.
            $totals = app(LineBuilder::class)->build([['description' => $name, 'quantity' => 1, 'unit_price' => $net]], $site->customer);
            // Righe e riepiloghi IVA: gli importi si leggono dai riepiloghi.
            $subscription = 'Modules\\Subscriptions\\Models\\Subscription';
            $subscription::query()->findOrFail($id)->saveTotals($totals);

            foreach (range(0, 2) as $k) {
                $from = $start->copy()->addMonthsNoOverflow($months * $k);
                $this->put('subscription_renewals', [
                    'subscription_id' => $id, 'period_start' => $from->toDateString(),
                    'period_end' => $from->copy()->addMonthsNoOverflow($months)->subDay()->toDateString(),
                    'net_total' => $net, 'gross_total' => round($net * 1.22, 2),
                ]);
            }
        }
    }

    private function orders(): void
    {
        $listId = $this->put('price_lists', ['name' => 'Listino aziende', 'is_default' => false, 'is_active' => true]);
        $group = $this->put('customer_groups', ['name' => 'Aziende convenzionate', 'price_list_id' => $listId]);

        foreach (CatalogItem::query()->where('sku', 'like', 'DEMO-%')->orderBy('id')->limit(8)->get() as $item) {
            $this->put('price_list_items', ['price_list_id' => $listId, 'catalog_item_id' => $item->id, 'discount_percent' => 10]);
        }
        foreach ($this->customers->take(6) as $customer) {
            $this->put('customer_sales_settings', ['customer_id' => $customer->id, 'customer_group_id' => $group]);
        }

        // Metà degli ordini risulta già consegnata.
        foreach (Document::query()->where('type', 'purchase_order')->orderBy('id')->get() as $i => $order) {
            if ($i % 2 !== 0 || ($version = $order->latestVersion) === null) {
                continue;
            }

            $delivery = $this->put('sales_deliveries', ['number' => $this->sequences->next('delivery'), 'document_id' => $order->id, 'delivered_on' => $this->ago(0, 10)->toDateString(), 'created_by_id' => $this->demo->id]);
            foreach ($version->lines as $line) {
                $this->put('sales_delivery_lines', ['sales_delivery_id' => $delivery, 'document_line_id' => $line->id, 'quantity' => $line->quantity]);
            }
        }
    }

    private function warehouse(): void
    {
        $ledger = app('Modules\\Warehouse\\Support\\StockLedger');
        $warehouses = [];

        foreach (['Magazzino centrale' => 'Bari', 'Furgone tecnici' => 'Mobile'] as $name => $location) {
            $warehouses[] = DB::table('warehouses')->where('name', $name)->value('id') ?? $this->put('warehouses', ['name' => $name, 'location' => $location, 'is_active' => true]);
        }

        foreach ($this->products as $i => $product) {
            $move = fn (string $type, int $quantity, array $extra = []) => $ledger->record($extra + [
                'type' => $type, 'catalog_item_id' => $product->id, 'warehouse_id' => $warehouses[0], 'quantity' => (string) $quantity, 'reason' => 'Movimento dimostrativo',
            ], $this->demo);

            $move('in', 40 + $i * 3, ['unit_cost' => (string) round((float) $product->base_price * 0.6, 2), 'reason' => 'Carico da fornitore']);
            $move('out', 6 + $i, ['reason' => 'Materiale per installazioni']);
            $move('transfer', 8, ['to_warehouse_id' => $warehouses[1], 'reason' => 'Rifornimento furgone']);

            // Due articoli sotto scorta, per far vedere l'avviso.
            DB::table('stock_levels')->where('warehouse_id', $warehouses[0])->where('catalog_item_id', $product->id)
                ->update(['min_quantity' => $i < 2 ? 60 : 5]);
        }
    }

    private function purchasing(): void
    {
        $suppliers = [];

        foreach (['Forniture Ottiche', 'Elettroingrosso Adriatico', 'Cavi e Reti'] as $i => $name) {
            $suppliers[] = $this->put('suppliers', ['name' => "{$name} S.r.l.", 'vat_number' => sprintf('9990000%04d', $i + 1), 'email' => Str::slug($name).'@example.com', 'phone' => sprintf('000 55%05d', 6000 + $i), 'is_active' => true]);
        }

        foreach (range(0, 11) as $i) {
            $ordered = $this->ago(2, 60);
            $status = ['ordered', 'ordered', 'draft', 'ordered', 'cancelled', 'ordered'][$i % 6];
            $order = $this->put('purchase_orders', [
                'number' => $this->sequences->next('purchase'), 'supplier_id' => $suppliers[$i % 3], 'status' => $status,
                'ordered_on' => $ordered->toDateString(), 'expected_on' => $ordered->copy()->addDays(10)->toDateString(), 'created_by_id' => $this->demo->id,
            ]);
            $lines = [];
            foreach ([$this->products[$i % $this->products->count()], $this->products[($i + 3) % $this->products->count()]] as $product) {
                $lines[] = $this->put('purchase_order_lines', ['purchase_order_id' => $order, 'catalog_item_id' => $product->id, 'description' => $product->name, 'quantity' => 10, 'unit_price' => round((float) $product->base_price * 0.6, 2)]);
            }

            if ($status === 'ordered' && $i % 2 === 0) {
                $receipt = $this->put('purchase_receipts', ['number' => $this->sequences->next('receipt'), 'purchase_order_id' => $order, 'received_on' => $ordered->copy()->addDays(7)->min(today())->toDateString(), 'created_by_id' => $this->demo->id]);
                foreach ($lines as $line) {
                    $this->put('purchase_receipt_lines', ['purchase_receipt_id' => $receipt, 'purchase_order_line_id' => $line, 'quantity' => 10]);
                }
            }
        }

        foreach (['Scala in alluminio', 'Giuntatrice per fibra', 'Misuratore di segnale'] as $i => $description) {
            $this->put('purchase_requests', ['description' => $description, 'quantity' => 1, 'reason' => 'Serve alla squadra esterna.', 'status' => ['pending', 'approved', 'rejected'][$i], 'requested_by_id' => $this->technicians[$i]->id]);
        }
    }

    private function projects(): void
    {
        $names = ['Cablaggio polo scolastico', 'Rete Wi-Fi porto turistico', 'Migrazione centralino', 'Fibra zona artigianale', 'Videosorveglianza parcheggio', 'Nuovo sito vetrina'];
        $tasks = ['Sopralluogo', 'Progetto esecutivo', 'Ordine materiali', 'Posa cavi', 'Configurazione apparati', 'Collaudo', 'Consegna al cliente'];

        foreach ($names as $i => $name) {
            // L'ultimo è già completato: tutte le sue date stanno nel passato.
            $start = today()->subDays($i === 5 ? 90 : 40 - $i * 7);
            $project = $this->put('projects', [
                'number' => $this->sequences->next('project'), 'name' => $name, 'description' => "{$name}: lavoro a fasi per il cliente.",
                'status' => ['active', 'active', 'active', 'planned', 'on_hold', 'completed'][$i], 'customer_id' => $this->customers[$i * 4]->id,
                'manager_id' => $this->demo->id, 'start_date' => $start->toDateString(), 'due_date' => $start->copy()->addDays(75)->toDateString(), 'hourly_rate' => 45,
            ]);
            $milestones = [
                $this->put('project_milestones', ['project_id' => $project, 'name' => 'Progettazione', 'due_date' => $start->copy()->addDays(15)->toDateString()]),
                $this->put('project_milestones', ['project_id' => $project, 'name' => 'Realizzazione', 'due_date' => $start->copy()->addDays(60)->toDateString()]),
            ];
            $previous = null;

            foreach ($tasks as $k => $title) {
                $from = $start->copy()->addDays($k * 9);
                $status = $i === 5 || $k < 3 - intdiv($i, 2) ? 'done' : ($k === 3 - intdiv($i, 2) ? 'doing' : ($k === 4 - intdiv($i, 2) ? 'review' : 'todo'));
                $assignee = $k % 3 === 0 ? $this->demo : $this->technicians[($i + $k) % 6];
                $task = $this->put('project_tasks', [
                    'project_id' => $project, 'project_milestone_id' => $milestones[$k < 3 ? 0 : 1], 'title' => $title, 'assignee_id' => $assignee->id,
                    'status' => $status, 'priority' => $k === 3 ? 'high' : 'normal', 'start_date' => $from->toDateString(), 'end_date' => $from->copy()->addDays(8)->toDateString(),
                    'estimated_hours' => 8 + $k * 2, 'progress' => ['done' => 100, 'doing' => 50, 'review' => 90, 'todo' => 0][$status],
                ]);

                if ($previous !== null) {
                    $this->put('task_dependencies', ['task_id' => $task, 'depends_on_id' => $previous]);
                }
                $previous = $task;

                if ($status !== 'todo') {
                    $this->put('project_task_comments', ['project_task_id' => $task, 'user_id' => $assignee->id, 'body' => 'Aggiornamento: tutto secondo programma.']);
                    $this->put('project_time_entries', ['project_id' => $project, 'project_task_id' => $task, 'user_id' => $assignee->id, 'worked_on' => $from->copy()->min(today())->toDateString(), 'hours' => 4 + $k % 4, 'description' => $title, 'billable' => true]);
                }
            }
        }
    }

    private function calendar(): void
    {
        $titles = ['Riunione di squadra', 'Chiamata con il cliente', 'Formazione sicurezza', 'Sopralluogo', 'Revisione preventivi', 'Inventario magazzino'];
        $owners = [$this->demo, ...$this->staff->take(4)->all()];

        foreach (range(-14, 30) as $i => $day) {
            $start = today()->addDays($day)->setTime(9 + $i % 8, 0);
            $event = $this->put('calendar_events', ['owner_id' => $owners[$i % 3 === 0 ? 0 : 1 + $i % 4]->id, 'title' => $titles[$i % 6], 'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'location' => $i % 2 === 0 ? 'Sala riunioni' : 'Online', 'is_private' => false]);
            $this->put('calendar_event_user', ['event_id' => $event, 'user_id' => $this->technicians[$i % 6]->id]);
        }
    }

    private function appointments(): void
    {
        $types = [];

        foreach (['Sopralluogo gratuito' => 45, 'Consulenza telefonica' => 30] as $name => $minutes) {
            $types[] = $type = $this->put('appointment_types', ['name' => $name, 'slug' => 'demo-'.Str::slug($name), 'duration_minutes' => $minutes, 'working_days' => json_encode([1, 2, 3, 4, 5]), 'is_public' => true, 'is_active' => true]);
            foreach ([$this->demo, $this->staff[0]] as $user) {
                $this->put('appointment_type_user', ['appointment_type_id' => $type, 'user_id' => $user->id]);
            }
        }

        foreach (range(-6, 17) as $i => $day) {
            $start = today()->addDays($day)->setTime(10 + $i % 6, 0);
            $customer = $this->customers[$i * 2];
            $this->put('appointments', [
                'appointment_type_id' => $types[$i % 2], 'user_id' => $i % 2 === 0 ? $this->demo->id : $this->staff[0]->id, 'customer_id' => $customer->id,
                'contact_name' => $customer->name, 'contact_email' => $customer->email, 'contact_phone' => $customer->phone,
                'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($i % 2 === 0 ? 45 : 30), 'status' => $i % 9 === 8 ? 'cancelled' : 'confirmed',
            ]);
        }
    }

    private function planning(): void
    {
        $monday = today()->startOfWeek();

        foreach ([$this->demo, ...$this->technicians->all()] as $i => $user) {
            foreach (range(0, 11) as $day) {
                $date = $monday->copy()->addDays($day);
                if (! $date->isWeekend()) {
                    $this->put('planning_shifts', ['user_id' => $user->id, 'starts_at' => $date->copy()->setTime(8 + $i % 2, 0), 'ends_at' => $date->copy()->setTime(17 + $i % 2, 0), 'note' => $i % 3 === 0 ? 'Reperibilità' : null]);
                }
            }
        }
    }

    private function todo(): void
    {
        foreach (['Richiamare i clienti in attesa', 'Controllare le fatture scadute', 'Preparare il materiale per domani', 'Aggiornare il listino', 'Rinnovare l\'assicurazione del furgone', 'Rispondere alle richieste dal sito', 'Ordinare i connettori', 'Scrivere la guida per il Wi-Fi'] as $i => $title) {
            $this->put('todo_tasks', ['user_id' => $this->demo->id, 'created_by_id' => $this->demo->id, 'title' => $title, 'due_on' => today()->addDays($i - 2)->toDateString(), 'is_important' => $i % 3 === 0, 'done_at' => $i % 4 === 3 ? now() : null]);
        }
    }

    private function approvals(): void
    {
        $categories = [];
        foreach (['Acquisti', 'Trasferte', 'Permessi interni'] as $name) {
            $categories[] = $this->put('approval_categories', ['name' => $name, 'approver_id' => $this->demo->id, 'is_active' => true]);
        }

        foreach (['Nuovo trapano a percussione', 'Trasferta a Milano', 'Accesso al magazzino nel fine settimana', 'Corso di giunzione fibra', 'Sostituzione notebook', 'Noleggio piattaforma aerea'] as $i => $title) {
            $status = ['pending', 'approved', 'pending', 'refused', 'approved', 'pending'][$i];
            $this->put('approval_requests', ['approval_category_id' => $categories[$i % 3], 'requester_id' => $this->technicians[$i]->id, 'approver_id' => $this->demo->id, 'title' => $title, 'description' => 'Richiesta per il lavoro delle prossime settimane.', 'amount' => ($i + 1) * 80, 'status' => $status, 'decided_at' => $status === 'pending' ? null : now()->subDays($i)]);
        }
    }

    private function attendance(): void
    {
        foreach ([$this->demo, ...$this->technicians->all(), ...$this->staff->all()] as $i => $user) {
            foreach (range(0, 20) as $back) {
                $day = today()->subDays($back);
                if ($day->isWeekend()) {
                    continue;
                }

                $in = $day->copy()->setTime(8, ($i * 7 + $back) % 25);
                $this->put('attendances', ['user_id' => $user->id, 'check_in' => $in, 'check_out' => $back === 0 ? null : $in->copy()->addHours(8)->addMinutes($back % 30)]);
            }
        }
    }

    private function hr(): void
    {
        app('Modules\\Hr\\Support\\HrDefaults')::ensureSeeded();

        $departments = [];
        foreach (['Tecnico' => 'TEC', 'Commerciale' => 'COM', 'Amministrazione' => 'AMM'] as $name => $code) {
            $departments[] = $this->put('hr_departments', ['name' => $name, 'code' => 'D-'.$code]);
        }

        $leaveTypes = DB::table('hr_leave_types')->orderBy('id')->pluck('id')->values();
        $categories = DB::table('hr_expense_categories')->orderBy('id')->pluck('id')->values();
        $people = [$this->demo, ...$this->technicians->all(), ...$this->staff->all()];

        foreach ($people as $i => $user) {
            [$first, $last] = array_pad(explode(' ', $user->name, 2), 2, 'Demo');
            $employee = $this->put('hr_employees', [
                'code' => $this->sequences->next('employee'), 'user_id' => $user->id, 'department_id' => $departments[$i === 0 ? 2 : ($i <= 6 ? 0 : 1)],
                'first_name' => $first, 'last_name' => $last, 'email' => $user->email, 'phone' => sprintf('000 55%05d', 7000 + $i),
                'job_title' => $i === 0 ? 'Responsabile' : ($i <= 6 ? 'Tecnico installatore' : 'Commerciale'),
                'contract_type' => $i % 6 === 5 ? 'fixed_term' : 'permanent', 'hired_at' => $this->ago(100, 1500)->toDateString(), 'status' => 'active',
            ]);

            $this->put('hr_leave_allocations', ['employee_id' => $employee, 'leave_type_id' => $leaveTypes[0], 'year' => today()->year, 'allocated' => 26]);
            $start = today()->addDays($i * 3 - 8);
            $this->put('hr_leave_requests', ['employee_id' => $employee, 'leave_type_id' => $leaveTypes[$i % 2 === 0 ? 0 : $i % $leaveTypes->count()], 'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addDays($i % 3)->toDateString(), 'quantity' => 1 + $i % 3, 'reason' => 'Motivi personali', 'status' => ['approved', 'pending', 'approved', 'rejected'][$i % 4], 'created_by' => $user->id]);

            if ($i % 3 === 0) {
                $report = $this->put('hr_expense_reports', ['code' => $this->sequences->next('expense_report'), 'employee_id' => $employee, 'title' => 'Trasferta del mese', 'period_from' => today()->subDays(30)->toDateString(), 'period_to' => today()->toDateString(), 'total_amount' => 86.50, 'status' => ['submitted', 'approved', 'reimbursed', 'draft', 'submitted'][intdiv($i, 3) % 5], 'created_by' => $user->id]);
                foreach ([['Pedaggio autostradale', 32.50], ['Pranzo di lavoro', 54.00]] as $k => [$description, $amount]) {
                    $this->put('hr_expense_items', ['expense_report_id' => $report, 'category_id' => $categories[$k * 2], 'expense_date' => $this->ago(1, 25)->toDateString(), 'description' => $description, 'amount' => $amount, 'payment_source' => 'personal']);
                }
            }
        }
    }

    private function talent(): void
    {
        $people = [$this->demo, ...$this->technicians->all()];

        foreach (['Giunzione fibra', 'Reti IP', 'Centralini VoIP', 'Lavori in quota', 'Relazione con il cliente'] as $i => $name) {
            $skill = DB::table('talent_skills')->where('name', $name)->value('id') ?? $this->put('talent_skills', ['name' => $name]);
            foreach ($people as $k => $user) {
                $this->put('talent_user_skills', ['skill_id' => $skill, 'user_id' => $user->id, 'level' => 1 + ($i + $k) % 4]);
            }
        }

        foreach ($people as $i => $user) {
            $this->put('talent_reviews', ['user_id' => $user->id, 'reviewer_id' => $this->demo->id, 'due_on' => today()->addDays($i * 9 - 20)->toDateString(), 'self_assessment' => $i % 2 === 0 ? 'Ho completato la formazione prevista.' : null, 'goals' => 'Seguire in autonomia le installazioni aziendali.', 'closed_at' => $i < 3 ? now()->subDays(5) : null]);
        }
    }

    private function recruitment(): void
    {
        foreach (['Tecnico installatore fibra', 'Addetto assistenza clienti', 'Commerciale di zona'] as $i => $title) {
            $position = $this->put('job_positions', ['title' => $title, 'slug' => 'demo-'.Str::slug($title), 'location' => self::CITIES[$i][0], 'description' => 'Cerchiamo una persona motivata da inserire in squadra.', 'is_published' => true]);

            foreach (['new', 'screening', 'interview', 'offer', 'refused'] as $k => $stage) {
                $name = self::FIRST_NAMES[($i * 5 + $k) % 16].' '.self::LAST_NAMES[($i + $k * 3) % 16];
                $this->put('job_applications', ['job_position_id' => $position, 'name' => $name, 'email' => Str::slug($name, '.').".cv{$i}{$k}@example.com", 'phone' => sprintf('000 55%05d', 8000 + $i * 10 + $k), 'message' => 'Invio la mia candidatura.', 'stage' => $stage, 'rating' => $k % 5]);
            }
        }
    }

    private function events(): void
    {
        foreach (['Open day fibra in azienda' => 12, 'Serata clienti: casa connessa' => 30, 'Corso base di sicurezza informatica' => -18] as $name => $days) {
            $start = today()->addDays($days)->setTime(18, 0);
            $event = $this->put('events', ['name' => $name, 'slug' => 'demo-'.Str::slug($name), 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(2), 'location' => 'Sala conferenze, Bari', 'description' => 'Ingresso libero su iscrizione.', 'seats' => 60, 'is_published' => true]);

            foreach ($this->customers->slice(abs($days), 14) as $k => $customer) {
                $this->put('event_registrations', ['event_id' => $event, 'name' => $customer->name, 'email' => $customer->email, 'phone' => $customer->phone, 'status' => $days < 0 ? ($k % 4 === 0 ? 'registered' : 'attended') : 'registered']);
            }
        }
    }

    private function courses(): void
    {
        foreach (['Sicurezza sul lavoro in quota', 'Giunzione della fibra ottica', 'Come parlare con il cliente'] as $i => $title) {
            $course = $this->put('courses', ['title' => $title, 'slug' => 'demo-'.Str::slug($title), 'summary' => 'Corso interno per la squadra.', 'is_published' => true, 'is_public' => $i === 2]);

            foreach (['Introduzione', 'Strumenti e materiali', 'Procedura passo per passo', 'Verifica finale'] as $position => $lesson) {
                $id = $this->put('course_lessons', ['course_id' => $course, 'title' => $lesson, 'body' => "Contenuto della lezione \"{$lesson}\".", 'position' => $position]);
                if ($position < 2) {
                    $this->put('course_completions', ['lesson_id' => $id, 'user_id' => $this->demo->id]);
                }
            }
        }
    }

    private function lunch(): void
    {
        foreach (range(0, 4) as $day) {
            foreach (['Orecchiette alle cime di rapa' => 8.50, 'Insalatona mista' => 6.00, 'Focaccia farcita' => 4.50] as $name => $price) {
                $dish = $this->put('lunch_dishes', ['served_on' => today()->addDays($day)->toDateString(), 'name' => $name, 'supplier' => 'Gastronomia di esempio', 'price' => $price, 'order_by' => '11:00:00']);
                if ($price > 8) {
                    foreach ($this->technicians->take(3) as $user) {
                        $this->put('lunch_orders', ['dish_id' => $dish, 'user_id' => $user->id, 'quantity' => 1, 'price' => $price]);
                    }
                }
            }
        }
    }

    private function fleet(): void
    {
        foreach (['Furgone compatto', 'Furgone medio', 'Citycar', 'Furgone con cestello'] as $i => $model) {
            $vehicle = $this->put('fleet_vehicles', ['plate' => "DEMO{$i}ZZ", 'model' => $model, 'driver_id' => $this->technicians[$i]->id, 'fuel' => 'Diesel', 'odometer' => 30000 + $i * 17000, 'is_active' => true]);

            foreach (['insurance' => 20 + $i * 40, 'inspection' => $i * 60 - 10, 'tax' => 90 + $i * 15] as $kind => $days) {
                $this->put('fleet_deadlines', ['vehicle_id' => $vehicle, 'kind' => $kind, 'due_on' => today()->addDays($days)->toDateString(), 'repeat_months' => 12]);
            }
            $this->put('fleet_services', ['vehicle_id' => $vehicle, 'performed_on' => $this->ago(20, 200)->toDateString(), 'description' => 'Tagliando e cambio pneumatici', 'cost' => 320, 'odometer' => 29000 + $i * 17000]);
        }
    }

    private function maintenance(): void
    {
        foreach (['Giuntatrice per fibra', 'Gruppo elettrogeno', 'Gruppo di continuità sala server', 'Condizionatore sala server', 'Scala telescopica'] as $i => $name) {
            $equipment = $this->put('maintenance_equipment', ['name' => $name, 'serial' => "DEMO-M{$i}", 'location' => 'Sede di Bari', 'owner_id' => $this->technicians[$i]->id, 'period_days' => 180, 'next_on' => today()->addDays($i * 25 - 15)->toDateString(), 'is_active' => true]);
            $stage = ['new', 'in_progress', 'repaired', 'new', 'repaired'][$i];
            $this->put('maintenance_requests', ['equipment_id' => $equipment, 'title' => "Controllo {$name}", 'description' => 'Verifica periodica e pulizia.', 'kind' => $i % 2 === 0 ? 'preventive' : 'corrective', 'stage' => $stage, 'requester_id' => $this->demo->id, 'assignee_id' => $this->technicians[$i]->id, 'scheduled_on' => today()->addDays($i * 4 - 5)->toDateString(), 'closed_at' => $stage === 'repaired' ? now()->subDays($i) : null]);
        }
    }

    private function manufacturing(): void
    {
        foreach (['Armadio di rete preassemblato' => [6, 3, 5], 'Kit installazione FWA' => [2, 0, 5]] as $name => $components) {
            $item = CatalogItem::query()->firstOrCreate(['sku' => 'DEMO-K'.$components[0]], ['type' => 'product', 'name' => $name, 'unit' => 'pz', 'base_price' => 320, 'tax_rate_id' => TaxRate::default()?->id, 'is_active' => true]);
            $bom = $this->put('manufacturing_boms', ['catalog_item_id' => $item->id, 'quantity' => 1, 'operations' => "Montaggio\nCablaggio\nCollaudo", 'is_active' => true]);
            $parts = collect($components)->map(fn (int $index): CatalogItem => $this->products[$index]);
            $parts->each(fn (CatalogItem $part) => $this->put('manufacturing_bom_lines', ['bom_id' => $bom, 'catalog_item_id' => $part->id, 'quantity' => 1]));

            foreach (['done', 'confirmed', 'draft'] as $k => $status) {
                $order = $this->put('manufacturing_orders', ['number' => $this->sequences->next('manufacturing'), 'bom_id' => $bom, 'catalog_item_id' => $item->id, 'quantity' => 2 + $k, 'status' => $status, 'planned_on' => today()->addDays($k * 5 - 5)->toDateString(), 'completed_at' => $status === 'done' ? now()->subDays(3) : null]);
                $parts->each(fn (CatalogItem $part) => $this->put('manufacturing_order_lines', ['production_id' => $order, 'catalog_item_id' => $part->id, 'quantity' => 2 + $k]));
                foreach (['Montaggio', 'Cablaggio', 'Collaudo'] as $step) {
                    $this->put('manufacturing_order_steps', ['production_id' => $order, 'name' => $step, 'done_by_id' => $status === 'done' ? $this->technicians[0]->id : null, 'done_at' => $status === 'done' ? now()->subDays(3) : null]);
                }
            }
        }
    }

    private function quality(): void
    {
        foreach (['Collaudo armadio' => 'Controllare serraggi, messa a terra ed etichette.', 'Verifica in ingresso apparati' => 'Accendere e controllare la versione del firmware.'] as $name => $instructions) {
            $point = $this->put('quality_points', ['name' => $name, 'instructions' => $instructions, 'is_active' => true]);
            foreach (['pass', 'pass', 'fail', null] as $k => $result) {
                $this->put('quality_checks', ['quality_point_id' => $point, 'reference' => 'LOTTO-'.($k + 1), 'result' => $result, 'note' => $result === 'fail' ? 'Etichetta mancante.' : null, 'checked_by_id' => $result === null ? null : $this->technicians[$k]->id, 'checked_at' => $result === null ? null : now()->subDays($k)]);
            }
        }
    }

    private function repairs(): void
    {
        $devices = ['Router Wi-Fi', 'ONT fibra', 'Telefono VoIP', 'Antenna FWA', 'Switch 8 porte', 'Access point'];

        foreach (range(0, 11) as $i) {
            $status = ['draft', 'confirmed', 'in_progress', 'done', 'done', 'cancelled'][$i % 6];
            $repair = $this->put('repairs', ['number' => $this->sequences->next('repair'), 'customer_id' => $this->customers[$i * 3]->id, 'technician_id' => $this->technicians[$i % 6]->id, 'device' => $devices[$i % 6], 'serial' => "DEMO-R{$i}", 'problem' => 'Non si accende correttamente.', 'work_done' => $status === 'done' ? 'Sostituito l\'alimentatore.' : null, 'status' => $status, 'under_warranty' => $i % 4 === 0, 'completed_at' => $status === 'done' ? now()->subDays($i) : null, 'created_at' => $this->ago(1, 30)]);
            $this->put('repair_parts', ['repair_id' => $repair, 'description' => 'Alimentatore 12V', 'quantity' => 1, 'unit_price' => 12, 'tax_rate_id' => TaxRate::default()?->id]);
        }
    }

    private function rental(): void
    {
        foreach (['Ponte radio temporaneo' => 25, 'Kit Wi-Fi per eventi' => 40, 'Router 4G di scorta' => 8, 'Misuratore ottico' => 30] as $name => $price) {
            $asset = $this->put('rental_assets', ['name' => $name, 'serial' => 'DEMO-N'.$price, 'daily_price' => $price, 'deposit' => $price * 4, 'tax_rate_id' => TaxRate::default()?->id, 'is_active' => true]);

            foreach (['returned' => -30, 'out' => -2, 'reserved' => 12] as $status => $offset) {
                $from = today()->addDays($offset);
                $this->put('rentals', ['number' => $this->sequences->next('rental'), 'asset_id' => $asset, 'customer_id' => $this->customers[($price + abs($offset)) % $this->customers->count()]->id, 'starts_on' => $from->toDateString(), 'ends_on' => $from->copy()->addDays(5)->toDateString(), 'delivered_on' => $status === 'reserved' ? null : $from->toDateString(), 'returned_on' => $status === 'returned' ? $from->copy()->addDays(5)->toDateString() : null, 'status' => $status, 'daily_price' => $price]);
            }
        }
    }

    private function pos(): void
    {
        $register = $this->put('pos_registers', ['name' => 'Cassa banco', 'has_tables' => false, 'is_active' => true]);

        foreach (range(6, 0) as $back) {
            $day = today()->subDays($back);
            $session = $this->put('pos_sessions', ['register_id' => $register, 'opened_by_id' => $this->demo->id, 'opening_cash' => 100, 'created_at' => $day->copy()->setTime(9, 0)]);
            $cash = 100.0;

            foreach (range(0, 4) as $k) {
                $product = $this->products[($back + $k) % $this->products->count()];
                $total = round((float) $product->base_price * 1.22, 2);
                $payment = $k % 2 === 0 ? 'cash' : 'card';
                $cash += $payment === 'cash' ? $total : 0;
                $this->put('pos_sales', [
                    'session_id' => $session, 'number' => $this->sequences->next('pos_sale'), 'status' => 'paid',
                    'lines' => json_encode([['catalog_item_id' => $product->id, 'description' => $product->name, 'quantity' => '1', 'price' => number_format($total, 2, '.', ''), 'tax_rate' => '22.00', 'amount' => number_format($total, 2, '.', '')]]),
                    'total' => $total, 'tax_total' => round($total - (float) $product->base_price, 2), 'payment' => $payment,
                    'received' => $payment === 'cash' ? $total : null, 'user_id' => $this->demo->id, 'paid_at' => $day->copy()->setTime(10 + $k, 15),
                ]);
            }

            if ($back > 0) {
                DB::table('pos_sessions')->where('id', $session)->update(['counted_cash' => round($cash, 2), 'expected_cash' => round($cash, 2), 'closed_at' => $day->copy()->setTime(18, 30)]);
            }
        }
    }

    private function shop(): void
    {
        foreach ($this->products->take(6) as $product) {
            if (! DB::table('shop_products')->where('catalog_item_id', $product->id)->exists()) {
                $this->put('shop_products', ['catalog_item_id' => $product->id, 'description' => "{$product->name}, pronto in consegna.", 'is_published' => true]);
            }
        }

        foreach (['new', 'new', 'confirmed', 'shipped', 'shipped', 'cancelled'] as $i => $status) {
            $product = $this->products[$i];
            $customer = $this->customers[$i * 5 + 1];
            $total = round((float) $product->base_price * 1.22, 2);
            $this->put('shop_orders', ['number' => $this->sequences->next('shop_order'), 'name' => $customer->name, 'email' => $customer->email, 'phone' => $customer->phone, 'address' => 'Via dei Gelsi 4, Bari', 'payment' => 'bank_transfer', 'lines' => json_encode([['catalog_item_id' => $product->id, 'description' => $product->name, 'quantity' => 1, 'net_price' => (string) $product->base_price, 'tax_rate_id' => $product->tax_rate_id, 'amount' => number_format($total, 2, '.', '')]]), 'total' => $total, 'status' => $status, 'created_at' => $this->ago(0, 20)]);
        }
    }

    private function signatures(): void
    {
        $quotes = Document::query()->where('type', 'quote')->whereNotNull('customer_id')->orderBy('id')->limit(8)->get();

        foreach ($quotes as $i => $document) {
            $status = ['pending', 'completed', 'pending', 'declined'][$i % 4];
            $version = $document->latestVersion;
            $customer = $this->customers->firstWhere('id', $document->customer_id);
            $request = $this->put('signature_requests', [
                'code' => $this->sequences->next('signature_request'), 'document_id' => $document->id, 'document_version_id' => $version?->id, 'customer_id' => $document->customer_id,
                'title' => "Firma offerta {$document->number}", 'status' => $status, 'original_sha256' => $version?->checksum,
                'expires_at' => now()->addDays(20), 'completed_at' => $status === 'completed' ? now()->subDays(2) : null, 'created_by' => $this->demo->id,
            ]);
            $signer = $this->put('signature_signers', [
                'signature_request_id' => $request, 'name' => $customer?->name, 'email' => $customer?->email, 'token_hash' => hash('sha256', Str::random(64)),
                'status' => ['completed' => 'signed', 'declined' => 'declined'][$status] ?? 'pending', 'signed_at' => $status === 'completed' ? now()->subDays(2) : null,
                'signature_type' => $status === 'completed' ? 'typed' : null, 'signature_data' => $status === 'completed' ? $customer?->name : null,
            ]);
            $this->put('signature_events', ['signature_request_id' => $request, 'signature_signer_id' => $signer, 'event' => 'created', 'actor' => $this->demo->name, 'occurred_at' => now()->subDays(5)]);
        }
    }

    private function knowledge(): void
    {
        $spaces = [
            'Guide per i tecnici' => ['internal', ['Come collaudare una linea FTTH', 'Configurare il router di un cliente', 'Procedura per un guasto radio']],
            'Aiuto per i clienti' => ['public', ['Come riavviare il router', 'Cambiare il nome del Wi-Fi', 'Leggere la fattura']],
        ];

        foreach ($spaces as $name => [$visibility, $articles]) {
            $space = $this->put('knowledge_spaces', ['name' => $name, 'slug' => 'demo-'.Str::slug($name), 'visibility' => $visibility, 'created_by' => $this->demo->id]);

            foreach ($articles as $i => $title) {
                $body = "## {$title}\n\n1. Controllare i cavi e le spie.\n2. Seguire i passaggi indicati.\n3. Se il problema resta, aprire un ticket.";
                $article = $this->put('knowledge_articles', ['space_id' => $space, 'title' => $title, 'slug' => 'demo-'.Str::slug($title), 'summary' => 'Guida rapida passo per passo.', 'body' => $body, 'status' => 'published', 'is_pinned' => $i === 0, 'views_count' => mt_rand(5, 200), 'helpful_yes' => mt_rand(1, 20), 'published_at' => $this->ago(5, 90), 'created_by' => $this->demo->id]);
                $this->put('knowledge_revisions', ['article_id' => $article, 'version_number' => 1, 'title' => $title, 'body' => $body, 'change_note' => 'Prima stesura', 'editor_id' => $this->demo->id]);
            }
        }
    }

    private function forum(): void
    {
        foreach (['Che velocità serve per lavorare da casa?', 'Dove metto il router per coprire due piani?', 'Si può tenere il vecchio numero di telefono?', 'Conviene la FWA in campagna?'] as $i => $title) {
            $topic = $this->put('forum_topics', ['title' => $title, 'body' => 'Buongiorno, vorrei un consiglio su questo.', 'author_name' => self::FIRST_NAMES[$i + 2], 'is_approved' => $i < 3, 'is_closed' => $i === 0]);
            $reply = $this->put('forum_replies', ['topic_id' => $topic, 'body' => 'Dipende da quante persone si collegano: possiamo verificarlo con un sopralluogo.', 'author_name' => $this->demo->name, 'user_id' => $this->demo->id, 'is_approved' => true]);
            if ($i === 0) {
                DB::table('forum_topics')->where('id', $topic)->update(['solution_id' => $reply]);
            }
        }
    }

    private function livechat(): void
    {
        foreach (range(0, 5) as $i) {
            $opened = now()->subHours($i * 7 + 1);
            $chat = $this->put('livechat_chats', ['token' => Str::random(64), 'visitor_name' => self::FIRST_NAMES[$i * 2], 'visitor_email' => "visitatore{$i}@example.com", 'agent_id' => $i === 0 ? null : $this->demo->id, 'closed_at' => $i > 2 ? $opened->copy()->addMinutes(20) : null, 'created_at' => $opened]);
            $this->put('livechat_messages', ['chat_id' => $chat, 'body' => 'Salve, coprite la mia zona con la fibra?', 'created_at' => $opened]);
            if ($i > 0) {
                $this->put('livechat_messages', ['chat_id' => $chat, 'user_id' => $this->demo->id, 'body' => 'Buongiorno! Mi indica via e comune? Controllo subito.', 'created_at' => $opened->copy()->addMinutes(2)]);
            }
        }
    }

    private function website(): void
    {
        foreach ([['page', 'Chi siamo'], ['page', 'Servizi per le aziende'], ['post', 'Arriva la fibra nella zona artigianale'], ['post', 'Cinque consigli per un Wi-Fi migliore']] as [$kind, $title]) {
            $this->put('website_pages', ['kind' => $kind, 'title' => $title, 'slug' => 'demo-'.Str::slug($title), 'summary' => 'Testo di esempio.', 'body' => "## {$title}\n\nQuesta è una pagina dimostrativa del sito.", 'in_menu' => $kind === 'page', 'is_published' => true, 'published_at' => $this->ago(2, 60)]);
        }

        foreach (range(0, 7) as $i) {
            $name = self::FIRST_NAMES[$i + 5].' '.self::LAST_NAMES[$i + 4];
            $this->put('website_messages', ['name' => $name, 'email' => Str::slug($name, '.')."{$i}@example.com", 'phone' => sprintf('000 55%05d', 9000 + $i), 'message' => 'Vorrei informazioni sulle vostre offerte.', 'read_at' => $i > 2 ? now() : null, 'created_at' => $this->ago(0, 15)]);
        }
    }

    private function marketing(): void
    {
        foreach (['Clienti attivi', 'Contatti dalle fiere'] as $i => $name) {
            $list = $this->put('marketing_lists', ['name' => $name, 'description' => 'Elenco dimostrativo', 'is_active' => true, 'created_by' => $this->demo->id]);
            $subscribers = [];

            foreach ($this->customers->slice($i * 30, 30) as $customer) {
                $subscribers[$customer->email] = $this->put('marketing_subscribers', ['list_id' => $list, 'customer_id' => $customer->id, 'email' => $customer->email, 'name' => $customer->name, 'status' => 'subscribed', 'unsubscribe_token' => Str::random(64)]);
            }

            foreach (['sent', 'draft'] as $status) {
                $sent = $status === 'sent' ? $this->ago(5, 30) : null;
                $campaign = $this->put('marketing_campaigns', ['code' => $this->sequences->next('marketing_campaign'), 'list_id' => $list, 'name' => $status === 'sent' ? "Novità fibra - {$name}" : "Promo stagionale - {$name}", 'subject' => 'Una connessione più veloce per te', 'from_name' => 'Rete Esempio', 'from_email' => 'news@example.com', 'body' => 'Ciao, scopri le nuove offerte.', 'status' => $status, 'sent_at' => $sent, 'created_by' => $this->demo->id]);

                if ($sent === null) {
                    continue;
                }

                $k = 0;
                foreach ($subscribers as $email => $subscriber) {
                    $this->put('marketing_deliveries', ['campaign_id' => $campaign, 'subscriber_id' => $subscriber, 'email' => $email, 'track_token' => Str::random(64), 'status' => 'sent', 'sent_at' => $sent, 'opened_at' => $k % 3 !== 0 ? $sent->copy()->addHours(3) : null, 'clicked_at' => $k % 5 === 1 ? $sent->copy()->addHours(4) : null]);
                    $k++;
                }
            }
        }

        $this->put('marketing_templates', ['name' => 'Comunicazione ai clienti', 'subject' => 'Aggiornamento sul tuo servizio', 'body' => 'Gentile cliente, ti informiamo che...', 'created_by' => $this->demo->id]);
    }

    private function surveys(): void
    {
        foreach (['Soddisfazione dopo l\'installazione', 'Cosa vorresti di più?'] as $title) {
            $survey = $this->put('surveys', ['title' => $title, 'introduction' => 'Bastano due minuti.', 'token' => Str::random(64), 'is_open' => true]);
            $rating = $this->put('survey_questions', ['survey_id' => $survey, 'label' => 'Come valuti il servizio?', 'type' => 'rating', 'is_required' => true]);
            $single = $this->put('survey_questions', ['survey_id' => $survey, 'label' => 'Come ci hai conosciuto?', 'type' => 'single', 'options' => json_encode(['Passaparola', 'Sito web', 'Volantino']), 'is_required' => true]);
            $text = $this->put('survey_questions', ['survey_id' => $survey, 'label' => 'Suggerimenti', 'type' => 'text', 'is_required' => false]);

            foreach (range(0, 17) as $i) {
                $this->put('survey_responses', ['survey_id' => $survey, 'answers' => json_encode([$rating => (string) (5 - $i % 3), $single => ['Passaparola', 'Sito web', 'Volantino'][$i % 4 % 3], $text => $i % 4 === 0 ? 'Tutto bene, personale gentile.' : null])]);
            }
        }
    }

    private function communications(): void
    {
        $subjects = ['Richiesta di informazioni sulla fibra', 'Spostamento appuntamento', 'Problema con la fattura', 'Conferma installazione', 'Preventivo per nuovo ufficio'];

        foreach (range(0, 17) as $i) {
            $customer = $this->customers[$i * 3 + 1];
            $sent = now()->subHours($i * 9 + 1);
            $channel = ['email', 'whatsapp', 'email', 'telegram'][$i % 4];
            $conversation = $this->put('conversations', ['channel' => $channel, 'subject' => $subjects[$i % 5], 'status' => ['open', 'open', 'pending', 'closed'][$i % 4], 'customer_id' => $customer->id, 'assignee_id' => $i % 3 === 0 ? null : $this->demo->id, 'contact_name' => $customer->name, 'contact_address' => $channel === 'email' ? $customer->email : $customer->phone, 'is_unread' => $i % 4 === 0, 'last_message_at' => $sent]);
            $this->put('conversation_messages', ['conversation_id' => $conversation, 'channel' => $channel, 'direction' => 'inbound', 'body' => "Buongiorno, scrivo per: {$subjects[$i % 5]}.", 'delivery_status' => 'received', 'sent_at' => $sent->copy()->subHour()]);
            $this->put('conversation_messages', ['conversation_id' => $conversation, 'channel' => $channel, 'direction' => 'outbound', 'body' => 'Grazie del messaggio, la ricontattiamo in giornata.', 'user_id' => $this->demo->id, 'delivery_status' => 'sent', 'sent_at' => $sent]);
        }

        foreach (range(0, 29) as $i) {
            $customer = $this->customers[$i * 2 + 1];
            $status = ['answered', 'answered', 'answered', 'missed', 'busy'][$i % 5];
            $this->put('communication_calls', ['customer_id' => $customer->id, 'user_id' => $this->demo->id, 'direction' => $i % 3 === 0 ? 'outbound' : 'inbound', 'status' => $status, 'phone' => $customer->phone, 'contact_name' => $customer->name, 'extension' => (string) (100 + $i % 4), 'duration_seconds' => $status === 'answered' ? mt_rand(30, 600) : 0, 'started_at' => now()->subHours($i * 5 + 1), 'follow_up_done' => $i > 8]);
        }

        foreach (['saluto' => ['Saluto', 'Buongiorno, grazie per averci contattato.'], 'orari' => ['Orari', 'Siamo disponibili dal lunedì al venerdì, 9-18.']] as $shortcut => [$title, $body]) {
            if (! DB::table('communication_canned_responses')->where('shortcut', $shortcut)->exists()) {
                $this->put('communication_canned_responses', ['shortcut' => $shortcut, 'title' => $title, 'body' => $body, 'created_by' => $this->demo->id]);
            }
        }

        $channel = $this->put('communication_team_channels', ['name' => 'Squadra tecnica', 'slug' => 'demo-squadra-tecnica', 'description' => 'Messaggi veloci tra ufficio e tecnici', 'is_private' => false, 'created_by' => $this->demo->id]);
        foreach ([$this->demo, ...$this->technicians->all()] as $user) {
            $this->put('communication_team_channel_members', ['channel_id' => $channel, 'user_id' => $user->id]);
        }
        foreach (['Buongiorno, oggi abbiamo sei interventi.', 'Sono arrivato dal primo cliente.', 'Mi serve un router di scorta sul furgone.', 'Te lo porto entro le 11.'] as $i => $body) {
            $this->put('communication_team_messages', ['channel_id' => $channel, 'user_id' => $i % 2 === 0 ? $this->demo->id : $this->technicians[$i]->id, 'body' => $body, 'created_at' => now()->subMinutes(120 - $i * 20)]);
        }
    }

    private function accounting(): void
    {
        $ledger = app('Modules\\Accounting\\Support\\Ledger');

        if (Schema::hasTable('invoices')) {
            $ledger->import(Carbon::today()->subYear(), Carbon::today(), $this->demo);
        }
    }

    // ----- Utilità ----------------------------------------------------------

    /**
     * Inserisce una riga, con le date se la tabella le ha.
     *
     * @param  array<string, mixed>  $values
     */
    private function put(string $table, array $values): int
    {
        $columns = $this->columns[$table] ??= Schema::getColumnListing($table);

        foreach (['created_at', 'updated_at'] as $column) {
            if (in_array($column, $columns, true)) {
                $values[$column] ??= $values['created_at'] ?? now();
            }
        }

        if (! in_array('id', $columns, true)) {
            DB::table($table)->insert($values);

            return 0;
        }

        return (int) DB::table($table)->insertGetId($values);
    }

    private function backdate(string $table, int $id, Carbon|CarbonImmutable $date): void
    {
        DB::table($table)->where('id', $id)->update(['created_at' => $date]);
    }

    private function ago(int $min, int $max): Carbon
    {
        return Carbon::now()->subDays(mt_rand($min, $max))->subMinutes(mt_rand(0, 600));
    }
}

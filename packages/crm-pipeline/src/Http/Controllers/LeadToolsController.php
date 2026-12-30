<?php

namespace Modules\CrmPipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\RecordActivity;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\CrmPipeline\Models\CrmStage;
use Modules\CrmPipeline\Models\Lead;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** L'agenda di chi richiamare e lo scambio dei lead in CSV. */
class LeadToolsController extends Controller
{
    /** Colonne del file, nell'ordine in cui si esportano. */
    private const COLUMNS = [
        'company_name' => 'Azienda', 'contact_name' => 'Referente', 'email' => 'Email', 'phone' => 'Telefono',
        'source' => 'Fonte', 'estimated_value' => 'Valore', 'expected_close_date' => 'Chiusura prevista', 'notes' => 'Note',
    ];

    private const MAX_ROWS = 2000;

    public function __construct(private readonly RecordVisibility $visibility) {}

    /** Tutte le cose da fare aperte sui lead visibili, dalla più urgente. */
    public function agenda(Request $request): JsonResponse
    {
        $leads = $this->visibility->scope(Lead::query(), $request->user(), 'leads')->get(['id', 'company_name', 'contact_name', 'phone', 'email'])->keyBy('id');

        $todos = RecordActivity::query()->open()
            ->where('subject_type', (new Lead)->getMorphClass())->whereIn('subject_id', $leads->keys())
            ->with('assignedTo:id,name')->orderBy('due_date')->orderBy('id')->limit(500)->get();

        return response()->json([
            'todos' => $todos->map(fn (RecordActivity $todo): array => [
                'id' => $todo->id,
                'type' => $todo->type,
                'summary' => $todo->summary,
                'due_date' => $todo->due_date->toDateString(),
                'assigned_to' => $todo->assignedTo?->only(['id', 'name']),
                'lead' => $leads[$todo->subject_id]->only(['id', 'company_name', 'contact_name', 'phone', 'email']),
            ]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->visibility->scope(Lead::query(), $request->user(), 'leads')->orderBy('company_name');
        $stages = CrmStage::query()->pluck('name', 'key');

        return response()->streamDownload(function () use ($query, $stages): void {
            $out = fopen('php://output', 'w');
            // Il BOM fa leggere gli accenti a Excel.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [...array_values(self::COLUMNS), 'Fase'], ';', escape: '');

            foreach ($query->lazy() as $lead) {
                $row = array_map(function (string $column) use ($lead): string {
                    $value = $column === 'expected_close_date' ? (string) $lead->expected_close_date?->toDateString() : (string) $lead->{$column};

                    // Un testo che inizia così verrebbe eseguito come formula dal foglio di calcolo.
                    return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
                }, array_keys(self::COLUMNS));

                fputcsv($out, [...$row, $stages[$lead->stage] ?? $lead->stage], ';', escape: '');
            }
        }, 'lead.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Importa da un CSV con le stesse intestazioni dell'esportazione. Tutto o niente. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt']], ['file.*' => 'Scegli un file CSV di al massimo 2 MB.']);

        $lines = file($request->file('file')->getRealPath(), FILE_IGNORE_NEW_LINES) ?: [];
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $lines[0] ?? '');
        $separator = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle, separator: $separator, escape: '') ?: [];
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($header[0] ?? ''));
        $columns = array_map(fn (?string $title): string|false => array_search(mb_strtolower(trim((string) $title)), array_map(mb_strtolower(...), self::COLUMNS), true), $header);

        if (! in_array('company_name', $columns, true)) {
            return back()->withErrors(['file' => 'Manca la colonna "Azienda" nella prima riga.']);
        }

        $rows = [];
        for ($line = 2; ($values = fgetcsv($handle, separator: $separator, escape: '')) !== false; $line++) {
            if ($values === [null]) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                return back()->withErrors(['file' => 'Al massimo '.self::MAX_ROWS.' righe per volta.']);
            }

            $row = [];
            foreach ($columns as $index => $column) {
                if ($column !== false) {
                    $value = trim((string) ($values[$index] ?? ''));
                    $row[$column] = $value === '' ? null : $value;
                }
            }
            if (isset($row['estimated_value'])) {
                $row['estimated_value'] = str_replace(',', '.', $row['estimated_value']);
            }

            $check = Validator::make($row, [
                'company_name' => ['required', 'string', 'max:255'],
                'contact_name' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50'],
                'source' => ['nullable', 'string', 'max:255'],
                'estimated_value' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
                'expected_close_date' => ['nullable', 'date'],
                'notes' => ['nullable', 'string', 'max:5000'],
            ]);
            if ($check->fails()) {
                return back()->withErrors(['file' => "Riga {$line}: ".$check->errors()->first()]);
            }
            $rows[] = $row;
        }

        // Chi ha già la stessa email tra i lead non si ripete.
        $known = Lead::query()->whereNotNull('email')->pluck('email')->map(fn (string $email): string => mb_strtolower($email))->flip();
        $stage = CrmStage::firstOpen()->key;
        $created = DB::transaction(function () use ($rows, $known, $stage, $request): int {
            $count = 0;
            foreach ($rows as $row) {
                $email = isset($row['email']) ? mb_strtolower($row['email']) : null;
                if ($email !== null && $known->has($email)) {
                    continue;
                }
                Lead::query()->create([...$row, 'stage' => $stage, 'stage_changed_at' => now(), 'owner_id' => $request->user()->id]);
                if ($email !== null) {
                    $known->put($email, true);
                }
                $count++;
            }

            return $count;
        });

        return back()->with('status', "Lead importati: {$created}. Saltati perché già presenti: ".(count($rows) - $created).'.');
    }
}

<?php

namespace App\Actions;

use App\Models\Customer;
use App\Support\Plugins\PluginRepository;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Illuminate\Support\Str;

/**
 * Cerca un cliente a partire dal nome pronunciato al telefono (già
 * trascritto dal riconoscimento vocale, quindi con possibili errori).
 *
 * Confronta il nome con la ragione sociale, con il "referente" importato
 * da Danea e con i nomi dei contatti. Il confronto ignora maiuscole,
 * accenti, punteggiatura e le forme societarie (s.r.l., spa, ...) e tollera
 * piccoli errori di trascrizione.
 */
class FindCustomerBySpokenName
{
    private const MIN_SCORE = 72;

    /** Distanza massima dal punteggio migliore per considerare un altro cliente "ambiguo". */
    private const AMBIGUITY_MARGIN = 6;

    private const MAX_RESULTS = 4;

    /** Parole senza valore identificativo in una ragione sociale. */
    private const NOISE_WORDS = [
        'srl', 'srls', 'spa', 'snc', 'sas', 'sapa', 'ss', 'scarl', 'soc', 'societa', 'ditta',
        'di', 'e', 'del', 'della', 'dei', 'il', 'la', 'lo', 'le', 'the', 'and',
        'sono', 'mi', 'chiamo', 'buongiorno', 'buonasera', 'salve', 'parlo', 'dalla', 'azienda',
        'ciao', 'pronto', 'allora', 'con', 'da', 'per', 'sto', 'parlando', 'chiamando', 'sarei',
    ];

    /** Forme societarie scritte anche con i puntini ("S.R.L.", "s.p.a.", "S. r. l."). */
    private const LEGAL_FORMS_PATTERN = '/\b(s\.?\s?r\.?\s?l\.?s?|s\.?\s?p\.?\s?a\.?|s\.?\s?n\.?\s?c\.?|s\.?\s?a\.?\s?s\.?)(?=\W|$)/';

    public function __construct(private readonly PluginRepository $plugins) {}

    /**
     * @return array{status: 'found'|'ambiguous'|'none', matches: list<array{customer: Customer, score: int}>}
     */
    public function __invoke(string $spokenName): array
    {
        $query = $this->normalize($spokenName);
        if ($query === '') {
            return ['status' => 'none', 'matches' => []];
        }

        $scores = [];
        foreach ($this->candidates() as $customerId => $names) {
            foreach ($names as $name) {
                $score = $this->score($query, $this->normalize($name));
                if ($score > ($scores[$customerId] ?? 0)) {
                    $scores[$customerId] = $score;
                }
            }
        }

        arsort($scores);
        $scores = array_filter($scores, fn (int $score): bool => $score >= self::MIN_SCORE);
        if ($scores === []) {
            return ['status' => 'none', 'matches' => []];
        }

        $best = max($scores);
        $closest = array_slice(
            array_filter($scores, fn (int $score): bool => $score >= $best - self::AMBIGUITY_MARGIN),
            0,
            self::MAX_RESULTS,
            true,
        );

        $customers = Customer::query()->with('sites')->whereKey(array_keys($closest))->get()->keyBy('id');
        $matches = [];
        foreach ($closest as $customerId => $score) {
            if ($customers->has($customerId)) {
                $matches[] = ['customer' => $customers->get($customerId), 'score' => $score];
            }
        }

        return [
            'status' => count($matches) === 1 ? 'found' : 'ambiguous',
            'matches' => $matches,
        ];
    }

    /** @return array<int, list<string>> Nomi confrontabili, per id cliente. */
    private function candidates(): array
    {
        $names = [];

        Customer::query()->whereNull('danea_excluded_at')->get(['id', 'name'])
            ->each(function (Customer $customer) use (&$names): void {
                $names[$customer->id][] = (string) $customer->name;
            });

        // Dati Danea solo se il plugin danea-sync è attivo: senza,
        // la ricerca resta comunque funzionante sui soli dati del core.
        if ($this->plugins->isEnabled('panel/danea-sync')) {
            DaneaCustomerProfile::query()->whereNotNull('customer_id')->whereNotNull('contact')->get(['customer_id', 'contact'])
                ->each(function (DaneaCustomerProfile $profile) use (&$names): void {
                    if (isset($names[$profile->customer_id]) && trim((string) $profile->contact) !== '') {
                        $names[$profile->customer_id][] = (string) $profile->contact;
                    }
                });
        }

        if ($this->plugins->isEnabled('panel/danea-sync')) {
            DaneaCustomerContact::query()->whereNotNull('name')->get(['customer_id', 'name'])
                ->each(function (DaneaCustomerContact $contact) use (&$names): void {
                    if (isset($names[$contact->customer_id]) && trim((string) $contact->name) !== '') {
                        $names[$contact->customer_id][] = (string) $contact->name;
                    }
                });
        }

        return $names;
    }

    private function normalize(string $text): string
    {
        // Le forme societarie vanno tolte PRIMA di eliminare la punteggiatura,
        // altrimenti "S.R.L." diventerebbe le tre parole "s r l".
        $ascii = Str::of(Str::ascii($text))->lower()
            ->replaceMatches(self::LEGAL_FORMS_PATTERN, ' ')
            ->replaceMatches('/[^a-z0-9 ]+/', ' ');

        return $ascii
            ->explode(' ')
            ->filter(fn (string $word): bool => $word !== '' && ! in_array($word, self::NOISE_WORDS, true))
            ->implode(' ');
    }

    private function score(string $query, string $candidate): int
    {
        if ($candidate === '') {
            return 0;
        }

        if ($query === $candidate) {
            return 100;
        }

        // Il cliente dice solo una parte del nome ("2B Forniture" per
        // "2B Forniture s.r.l. Esempio"): tutte le sue parole sono nel nome.
        $candidateWords = explode(' ', $candidate);
        $queryWords = explode(' ', $query);
        $contained = count(array_diff($queryWords, $candidateWords)) === 0;
        $score = $contained && strlen($query) >= 4 ? 92 : 0;

        // Il riconoscimento vocale spesso unisce o separa le parole
        // ("deprova" / "de prova"): si confronta anche senza spazi.
        $compactQuery = str_replace(' ', '', $query);
        $compactCandidate = str_replace(' ', '', $candidate);
        if (strlen($compactQuery) >= 5 && str_contains($compactCandidate, $compactQuery)) {
            $score = max($score, 90);
        }

        similar_text($query, $candidate, $percent);
        $score = max($score, (int) round($percent));

        similar_text($compactQuery, $compactCandidate, $compactPercent);
        $score = max($score, (int) round($compactPercent));

        $distance = levenshtein(substr($query, 0, 255), substr($candidate, 0, 255));
        $longest = max(strlen($query), strlen($candidate));
        $score = max($score, (int) round((1 - $distance / $longest) * 100));

        return $score;
    }
}

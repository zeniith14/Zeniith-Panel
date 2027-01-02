<?php

namespace Modules\Billing\Support;

use App\Rules\FiscalCode;
use App\Rules\VatNumber;
use App\Support\CountryCode;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

/**
 * Genera l'XML conforme alle specifiche FatturaPA v1.2.2 (FPR12 / FPA12)
 * pronto per il caricamento/invio allo SDI.
 */
final class FatturaPaXmlBuilder
{
    private const NAMESPACE_URI = 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2';

    /**
     * @return array{filename: string, xml: string, transmission_id: string}
     */
    public function build(Invoice $invoice, ?BillingSetting $settings = null): array
    {
        $settings ??= BillingSetting::current();
        $invoice->loadMissing(['customer', 'lines', 'taxSummaries', 'installments', 'creditForInvoice']);

        $this->validatePrerequisites($invoice, $settings);

        $snapshot = is_array($invoice->billing_snapshot) && $invoice->billing_snapshot !== []
            ? $invoice->billing_snapshot
            : Invoice::buildSnapshot($invoice->customer);

        $transmissionId = $invoice->sdi_transmission_id
            ?: str_pad(strtoupper(base_convert((string) $invoice->id, 10, 36)), 5, '0', STR_PAD_LEFT);

        $sdiCode = strtoupper(trim((string) ($snapshot['sdi_code'] ?? '')));
        $isPa = strlen($sdiCode) === 6;
        $formato = $isPa ? 'FPA12' : 'FPR12';
        // Cliente estero senza codice destinatario: lo SdI vuole XXXXXXX.
        $isForeign = CountryCode::iso($snapshot['country'] ?? null) !== 'IT';
        $codiceDestinatario = $sdiCode !== '' ? $sdiCode : ($isForeign ? 'XXXXXXX' : '0000000');
        $pecDestinatario = $codiceDestinatario === '0000000' ? trim((string) ($snapshot['pec'] ?? '')) : '';

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        $root = $doc->createElementNS(self::NAMESPACE_URI, 'p:FatturaElettronica');
        $root->setAttribute('versione', $formato);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $doc->appendChild($root);

        $header = $this->appendElement($doc, $root, 'FatturaElettronicaHeader');
        $this->buildDatiTrasmissione($doc, $header, $settings, $transmissionId, $formato, $codiceDestinatario, $pecDestinatario);
        $this->buildCedentePrestatore($doc, $header, $settings);
        $this->buildCessionarioCommittente($doc, $header, $snapshot);

        $body = $this->appendElement($doc, $root, 'FatturaElettronicaBody');
        $this->buildDatiGenerali($doc, $body, $invoice);
        $this->buildDatiBeniServizi($doc, $body, $invoice);
        $this->buildDatiPagamento($doc, $body, $invoice, $settings);

        $xml = (string) $doc->saveXML();
        $cleanVat = $settings->cleanVatNumber();
        $country = strtoupper($settings->sdi_transmitter_country ?: 'IT');

        return [
            'filename' => "{$country}{$cleanVat}_{$transmissionId}.xml",
            'xml' => $xml,
            'transmission_id' => $transmissionId,
        ];
    }

    private function validatePrerequisites(Invoice $invoice, BillingSetting $settings): void
    {
        if ($invoice->issued_at === null || blank($invoice->number)) {
            throw new InvalidArgumentException('Emetti il documento prima di generare l\'XML FatturaPA.');
        }

        if ($invoice->legacy_unsplit || $invoice->lines->isEmpty()) {
            throw new InvalidArgumentException('Impossibile generare l\'XML FatturaPA senza righe e dettaglio IVA.');
        }

        $missingCompany = $settings->missingForIssue();

        if ($missingCompany !== []) {
            throw new InvalidArgumentException('Configura i dati fiscali dell\'azienda prima di generare l\'XML (mancano: '.implode(', ', $missingCompany).').');
        }

        $snapshot = is_array($invoice->billing_snapshot) && $invoice->billing_snapshot !== []
            ? $invoice->billing_snapshot
            : Invoice::buildSnapshot($invoice->customer);

        if (blank($snapshot['vat_number'] ?? null) && blank($snapshot['fiscal_code'] ?? null)) {
            throw new InvalidArgumentException('Il cliente non ha Partita IVA né Codice Fiscale: completa l\'anagrafica prima di generare l\'XML.');
        }

        if (filled($snapshot['vat_number'] ?? null) && ! VatNumber::passes((string) $snapshot['vat_number'])) {
            throw new InvalidArgumentException('La Partita IVA del cliente non è valida: correggi l\'anagrafica.');
        }

        if (filled($snapshot['fiscal_code'] ?? null) && ! FiscalCode::passes(trim((string) $snapshot['fiscal_code']))) {
            throw new InvalidArgumentException('Il Codice Fiscale del cliente non è valido: correggi l\'anagrafica.');
        }

        if (CountryCode::iso($snapshot['country'] ?? null) === null) {
            throw new InvalidArgumentException('Nazione della sede non riconosciuta: scrivi la sigla a due lettere (per esempio IT).');
        }
    }

    private function buildDatiTrasmissione(
        DOMDocument $doc,
        DOMElement $header,
        BillingSetting $settings,
        string $transmissionId,
        string $formato,
        string $codiceDestinatario,
        string $pecDestinatario,
    ): void {
        $dt = $this->appendElement($doc, $header, 'DatiTrasmissione');
        $idTrasm = $this->appendElement($doc, $dt, 'IdTrasmittente');
        $this->appendText($doc, $idTrasm, 'IdPaese', strtoupper($settings->sdi_transmitter_country ?: 'IT'));
        $this->appendText($doc, $idTrasm, 'IdCodice', $settings->sdi_transmitter_code ?: $settings->cleanVatNumber());
        $this->appendText($doc, $dt, 'ProgressivoInvio', $transmissionId);
        $this->appendText($doc, $dt, 'FormatoTrasmissione', $formato);
        $this->appendText($doc, $dt, 'CodiceDestinatario', $codiceDestinatario);

        if ($pecDestinatario !== '') {
            $this->appendText($doc, $dt, 'PECDestinatario', $pecDestinatario);
        }
    }

    private function buildCedentePrestatore(DOMDocument $doc, DOMElement $header, BillingSetting $settings): void
    {
        $cp = $this->appendElement($doc, $header, 'CedentePrestatore');
        $da = $this->appendElement($doc, $cp, 'DatiAnagrafici');

        $idFiscale = $this->appendElement($doc, $da, 'IdFiscaleIVA');
        $this->appendText($doc, $idFiscale, 'IdPaese', strtoupper($settings->country ?: 'IT'));
        $this->appendText($doc, $idFiscale, 'IdCodice', $settings->cleanVatNumber());

        if (filled($settings->fiscal_code)) {
            $this->appendText($doc, $da, 'CodiceFiscale', strtoupper(trim($settings->fiscal_code)));
        }

        $anag = $this->appendElement($doc, $da, 'Anagrafica');
        $this->appendText($doc, $anag, 'Denominazione', mb_substr(trim((string) $settings->company_name), 0, 80));
        $this->appendText($doc, $da, 'RegimeFiscale', $settings->tax_regime ?: 'RF01');

        $sede = $this->appendElement($doc, $cp, 'Sede');
        $this->appendText($doc, $sede, 'Indirizzo', mb_substr(trim((string) $settings->address), 0, 60));
        $this->appendText($doc, $sede, 'CAP', preg_replace('/[^0-9]/', '', (string) $settings->postal_code) ?: '00000');
        $this->appendText($doc, $sede, 'Comune', mb_substr(trim((string) $settings->city), 0, 60));
        if (filled($settings->province)) {
            $this->appendText($doc, $sede, 'Provincia', strtoupper(mb_substr(trim($settings->province), 0, 2)));
        }
        $this->appendText($doc, $sede, 'Nazione', strtoupper($settings->country ?: 'IT'));
    }

    /** @param array<string, mixed> $snapshot */
    private function buildCessionarioCommittente(DOMDocument $doc, DOMElement $header, array $snapshot): void
    {
        $cc = $this->appendElement($doc, $header, 'CessionarioCommittente');
        $da = $this->appendElement($doc, $cc, 'DatiAnagrafici');

        $cleanVat = $this->cleanVat((string) ($snapshot['vat_number'] ?? ''));
        // La sigla del paese sta già in IdPaese.
        $prefix = (string) CountryCode::iso($snapshot['country'] ?? null);
        if ($prefix !== 'IT' && str_starts_with(strtoupper($cleanVat), $prefix)) {
            $cleanVat = substr($cleanVat, 2);
        }
        if ($cleanVat !== '') {
            $idFiscale = $this->appendElement($doc, $da, 'IdFiscaleIVA');
            $this->appendText($doc, $idFiscale, 'IdPaese', (string) CountryCode::iso($snapshot['country'] ?? null));
            $this->appendText($doc, $idFiscale, 'IdCodice', $cleanVat);
        }

        if (filled($snapshot['fiscal_code'] ?? null)) {
            $this->appendText($doc, $da, 'CodiceFiscale', strtoupper(trim((string) $snapshot['fiscal_code'])));
        }

        $anag = $this->appendElement($doc, $da, 'Anagrafica');
        $this->appendText($doc, $anag, 'Denominazione', mb_substr(trim((string) ($snapshot['name'] ?? 'Cliente')), 0, 80));

        $sede = $this->appendElement($doc, $cc, 'Sede');
        $street = trim((string) ($snapshot['street'] ?? $snapshot['address'] ?? 'Non indicato'));
        $this->appendText($doc, $sede, 'Indirizzo', mb_substr($street !== '' ? $street : 'Non indicato', 0, 60));
        $cap = preg_replace('/[^0-9]/', '', (string) ($snapshot['postal_code'] ?? ''));
        $this->appendText($doc, $sede, 'CAP', strlen($cap) === 5 ? $cap : '00000');
        $city = trim((string) ($snapshot['city'] ?? 'Non indicato'));
        $this->appendText($doc, $sede, 'Comune', mb_substr($city !== '' ? $city : 'Non indicato', 0, 60));
        if (filled($snapshot['province'] ?? null)) {
            $this->appendText($doc, $sede, 'Provincia', strtoupper(mb_substr(trim((string) $snapshot['province']), 0, 2)));
        }
        $this->appendText($doc, $sede, 'Nazione', (string) CountryCode::iso($snapshot['country'] ?? null));
    }

    private function buildDatiGenerali(DOMDocument $doc, DOMElement $body, Invoice $invoice): void
    {
        $dg = $this->appendElement($doc, $body, 'DatiGenerali');
        $dgd = $this->appendElement($doc, $dg, 'DatiGeneraliDocumento');

        $this->appendText($doc, $dgd, 'TipoDocumento', $invoice->isCreditNote() ? 'TD04' : 'TD01');
        $this->appendText($doc, $dgd, 'Divisa', 'EUR');
        $this->appendText($doc, $dgd, 'Data', $invoice->issued_at->format('Y-m-d'));
        $this->appendText($doc, $dgd, 'Numero', mb_substr((string) $invoice->number, 0, 20));
        $this->appendText($doc, $dgd, 'ImportoTotaleDocumento', $this->formatAmount((string) $invoice->amount, $invoice->isCreditNote()));

        if (filled($invoice->description)) {
            $this->appendText($doc, $dgd, 'Causale', mb_substr(trim($invoice->description), 0, 200));
        }

        if ($invoice->isCreditNote() && $invoice->creditForInvoice !== null && filled($invoice->creditForInvoice->number)) {
            $ref = $this->appendElement($doc, $dg, 'DatiFattureCollegate');
            $this->appendText($doc, $ref, 'IdDocumento', mb_substr((string) $invoice->creditForInvoice->number, 0, 20));
            if ($invoice->creditForInvoice->issued_at !== null) {
                $this->appendText($doc, $ref, 'Data', $invoice->creditForInvoice->issued_at->format('Y-m-d'));
            }
        }
    }

    private function buildDatiBeniServizi(DOMDocument $doc, DOMElement $body, Invoice $invoice): void
    {
        $dbs = $this->appendElement($doc, $body, 'DatiBeniServizi');
        $negate = $invoice->isCreditNote();

        foreach ($invoice->lines as $index => $line) {
            $dl = $this->appendElement($doc, $dbs, 'DettaglioLinee');
            $this->appendText($doc, $dl, 'NumeroLinea', (string) ($index + 1));
            $this->appendText($doc, $dl, 'Descrizione', mb_substr(trim((string) $line->description), 0, 1000));
            $this->appendText($doc, $dl, 'Quantita', $this->formatDecimal((string) $line->quantity));

            if (filled($line->unit)) {
                $this->appendText($doc, $dl, 'UnitaMisura', mb_substr(trim((string) $line->unit), 0, 10));
            }

            $this->appendText($doc, $dl, 'PrezzoUnitario', $this->formatDecimal((string) $line->unit_price, $negate));

            if (bccomp((string) $line->discount_percent, '0', 2) > 0) {
                $sconto = $this->appendElement($doc, $dl, 'ScontoMaggiorazione');
                $this->appendText($doc, $sconto, 'Tipo', 'SC');
                $this->appendText($doc, $sconto, 'Percentuale', number_format((float) $line->discount_percent, 2, '.', ''));
            }

            $this->appendText($doc, $dl, 'PrezzoTotale', $this->formatAmount((string) $line->net_total, $negate));
            $this->appendText($doc, $dl, 'AliquotaIVA', number_format((float) $line->tax_rate, 2, '.', ''));

            if ((float) $line->tax_rate == 0.0 && filled($line->tax_natura)) {
                $this->appendText($doc, $dl, 'Natura', (string) $line->tax_natura);
            }
        }

        foreach ($invoice->taxSummaries as $summary) {
            $dr = $this->appendElement($doc, $dbs, 'DatiRiepilogo');
            $this->appendText($doc, $dr, 'AliquotaIVA', number_format((float) $summary->tax_rate, 2, '.', ''));

            $hasNatura = (float) $summary->tax_rate == 0.0 && filled($summary->tax_natura);
            if ($hasNatura) {
                $this->appendText($doc, $dr, 'Natura', (string) $summary->tax_natura);
            }

            $this->appendText($doc, $dr, 'ImponibileImporto', $this->formatAmount((string) $summary->taxable_total, $negate));
            $this->appendText($doc, $dr, 'Imposta', $this->formatAmount((string) $summary->tax_total, $negate));

            if (! $hasNatura) {
                $this->appendText($doc, $dr, 'EsigibilitaIVA', $summary->tax_esigibilita ?: 'I');
            }
        }
    }

    private function buildDatiPagamento(DOMDocument $doc, DOMElement $body, Invoice $invoice, BillingSetting $settings): void
    {
        $dp = $this->appendElement($doc, $body, 'DatiPagamento');
        $installments = $invoice->installments;
        $method = $invoice->payment_method_code ?: $settings->default_payment_method ?: 'MP05';
        $negate = $invoice->isCreditNote();

        $this->appendText($doc, $dp, 'CondizioniPagamento', $installments->count() > 1 ? 'TP01' : 'TP02');

        if ($installments->isNotEmpty()) {
            foreach ($installments as $item) {
                $det = $this->appendElement($doc, $dp, 'DettaglioPagamento');
                $this->appendText($doc, $det, 'ModalitaPagamento', $method);
                $this->appendText($doc, $det, 'DataScadenzaPagamento', $item->due_date->format('Y-m-d'));
                $this->appendText($doc, $det, 'ImportoPagamento', $this->formatAmount((string) $item->amount, $negate));
                if (filled($settings->iban)) {
                    $this->appendText($doc, $det, 'IBAN', strtoupper(preg_replace('/\s+/', '', $settings->iban) ?? ''));
                }
            }

            return;
        }

        $det = $this->appendElement($doc, $dp, 'DettaglioPagamento');
        $this->appendText($doc, $det, 'ModalitaPagamento', $method);
        if ($invoice->due_date !== null) {
            $this->appendText($doc, $det, 'DataScadenzaPagamento', $invoice->due_date->format('Y-m-d'));
        }
        $this->appendText($doc, $det, 'ImportoPagamento', $this->formatAmount((string) $invoice->amount, $negate));
        if (filled($settings->iban)) {
            $this->appendText($doc, $det, 'IBAN', strtoupper(preg_replace('/\s+/', '', $settings->iban) ?? ''));
        }
    }

    /**
     * La nota di credito (TD04) si scrive coi segni della fattura: si invertono
     * tutti gli importi, non il valore assoluto, o uno sconto o uno storno
     * cambierebbe verso.
     */
    private function formatAmount(string $value, bool $negate): string
    {
        if ($negate) {
            $value = bcsub('0', $value, 8);
        }

        return number_format((float) $value, 2, '.', '');
    }

    /** Quantità e prezzo unitario: da 2 a 8 decimali, o lo SdI non ritrova il totale di riga. */
    private function formatDecimal(string $value, bool $negate = false): string
    {
        if ($negate) {
            $value = bcsub('0', $value, 8);
        }

        [$integer, $decimals] = explode('.', bcadd($value, '0', 8));

        return $integer.'.'.str_pad(rtrim($decimals, '0'), 2, '0');
    }

    private function cleanVat(string $vat): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $vat) ?? '';

        if (str_starts_with(strtoupper($clean), 'IT') && strlen($clean) > 2) {
            return substr($clean, 2);
        }

        return $clean;
    }

    private function appendElement(DOMDocument $doc, DOMElement $parent, string $name): DOMElement
    {
        $el = $doc->createElement($name);
        $parent->appendChild($el);

        return $el;
    }

    private function appendText(DOMDocument $doc, DOMElement $parent, string $name, string $value): DOMElement
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);

        return $el;
    }
}

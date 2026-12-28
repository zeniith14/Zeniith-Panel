<?php

namespace App\Support;

/**
 * Fase 2 "Estensione bot per dati hardware/rete" (15/09/2026, richiesto
 * esplicitamente): estratta da ZabbixApiService::formatNetworkSpeed()
 * (che continua a usarla) per essere condivisa anche dalla raccolta
 * diretta via ZeniithAgent (WindowsHostReportRenderer::hostFromRemoteMetrics()),
 * così un cliente con Zabbix e uno senza vedono la stessa identica
 * etichetta ("1,0 Gbps"/"100 Mbps") per la stessa velocità, indipendentemente
 * da quale delle due fonti l'ha misurata.
 */
class NetworkSpeedFormatter
{
    /**
     * Indurimento (15/09/2026, richiesto esplicitamente dopo il debug
     * reale della Fase 2): $bitsPerSecond arriva da un payload esterno
     * (JSON dell'agente) mai tipizzato a monte - un valore malformato
     * (stringa non numerica, array, oggetto) non deve mai generare un
     * TypeError che blocca l'intero report di un cliente per un solo PC
     * con un dato sporco. Accetta quindi `mixed` e tratta come "dato non
     * disponibile" (null) tutto ciò che non è un numero o una stringa
     * numerica valida, invece di richiedere un tipo scalare a monte.
     */
    public static function format(mixed $bitsPerSecond): ?string
    {
        if (! is_numeric($bitsPerSecond)) {
            return null;
        }

        $bitsPerSecond = (float) $bitsPerSecond;
        if ($bitsPerSecond <= 0) {
            return null;
        }

        $mbps = $bitsPerSecond / 1_000_000;

        return $mbps >= 1000
            ? number_format($mbps / 1000, 1, ',', '').' Gbps'
            : number_format($mbps, 0, ',', '').' Mbps';
    }
}

<?php

namespace App\Exceptions;

use RuntimeException;

/** Il messaggio è scritto per l'utente: non contiene risposte del servizio né chiavi. */
class AiUnavailable extends RuntimeException {}

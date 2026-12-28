<?php

use App\Support\Documents\DefaultDocumentPlaceholders;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::markExistingAsManual();
        DefaultDocumentPlaceholders::ensureDefaultVoipQuoteTemplate();
        DefaultDocumentPlaceholders::ensureDefaultVideoSurveillanceQuoteTemplate();
    }

    public function down(): void {}
};

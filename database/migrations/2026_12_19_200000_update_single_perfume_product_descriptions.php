<?php

use App\Services\SinglePerfumeProductService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SinglePerfumeProductService::class)->syncFromCustomCombo(
            ['6ml' => 199.0, '15ml' => 349.0, '30ml' => 499.0],
            70.0,
            100,
            false
        );
    }

    public function down(): void
    {
        // Updated product descriptions are preserved.
    }
};

<?php

use App\Services\SinglePerfumeProductService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SinglePerfumeProductService::class)->syncFromCustomCombo(
            ['5ml' => 149.0],
            70.0,
            100,
            true
        );
    }

    public function down(): void
    {
        // Generated 5ml category and products are kept unless manually removed.
    }
};

<?php
use Illuminate\Database\Migrations\Migration;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Eggs;

return new class () extends Migration {
    public function up(): void
    {
        if (class_exists(Eggs::class)) {
            Eggs::importOnce();
        }
    }

    public function down(): void
    {
    }
};

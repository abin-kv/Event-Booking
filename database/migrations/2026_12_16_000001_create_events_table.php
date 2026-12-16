<?php

declare(strict_types=1);

use App\Enums\EventStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organiser_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->string('venue');
            $table->dateTime('date')->index();
            $table->unsignedInteger('total_seats');
            $table->unsignedInteger('available_seats');
            $table->decimal('price', 10, 2);
            $table->string('poster_path')->nullable();
            $table->string('status')->default(EventStatus::Draft->value)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};

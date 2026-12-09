<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contacto opcional del jugador, que solo rellena el organizador: el
     * correo recibe los avisos de cada fase de la quedada y el teléfono abre
     * su chat de WhatsApp con el mensaje preparado.
     */
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->string('contact_email')->nullable()->after('color');
            $table->string('contact_phone', 32)->nullable()->after('contact_email');
            $table->timestamp('email_unsubscribed_at')->nullable()->after('contact_phone');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn(['contact_email', 'contact_phone', 'email_unsubscribed_at']);
        });
    }
};

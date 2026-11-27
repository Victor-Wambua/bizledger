<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('totp_secret')->nullable();          // encrypted at rest (model cast)
            $t->timestamp('totp_confirmed_at')->nullable();
            $t->unsignedBigInteger('totp_last_step')->default(0); // replay protection
            $t->unsignedTinyInteger('mfa_failures')->default(0);
            $t->timestamp('mfa_locked_until')->nullable();
        });
        Schema::create('recovery_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('code_hash', 64)->index();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_codes');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['totp_secret', 'totp_confirmed_at', 'totp_last_step', 'mfa_failures', 'mfa_locked_until']);
        });
    }
};

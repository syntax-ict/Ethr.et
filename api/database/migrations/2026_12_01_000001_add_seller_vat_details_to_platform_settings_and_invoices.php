<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who sells ETHR, for a VAT invoice.
 *
 * Syntax Technology, the business that owns and sells ETHR, is VAT-registered
 * (docs/legal/LEGAL-REGISTRATION-REGISTER.md L29, L30), and its prices exclude
 * VAT (owner, 2026-12-01). The platform settings hold the seller's legal name,
 * TIN and VAT registration number, entered in the console and never committed.
 * Each invoice keeps a copy of them and of the rate as they were when it was
 * issued, so a later change to the settings cannot rewrite an issued invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->string('seller_legal_name', 255)->nullable();
            $table->string('seller_tin', 20)->nullable();
            $table->string('seller_vat_number', 30)->nullable();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->json('seller')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn('seller');
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['seller_legal_name', 'seller_tin', 'seller_vat_number']);
        });
    }
};

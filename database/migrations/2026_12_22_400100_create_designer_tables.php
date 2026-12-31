<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('designer_templates', static function (Blueprint $table): void {
            $table->id();
            // Interner Name, nur im Admin sichtbar.
            $table->string('name');
            $table->boolean('is_active')->default(true);
            // Freigegebene Funktionen: text, logos, colors, symbols, back.
            $table->json('features');
            // Farben (#rrggbb) für Grund, Text und Symbole; free_color erlaubt beliebige Farben.
            $table->json('palette')->nullable();
            $table->boolean('free_color')->default(false);
            $table->json('fonts')->nullable();
            $table->unsignedTinyInteger('max_logos')->default(3);
            $table->unsignedSmallInteger('max_upload_mb')->default(10);
            // Shops (Kanalschlüssel), in denen der Designer die Produktseite übernimmt.
            $table->json('channels')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('designer_template_sizes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('template_id')->constrained('designer_templates')->cascadeOnDelete();
            $table->json('label');
            // Endformat in mm; Beschnitt außen, Sicherheitsabstand innen.
            $table->decimal('width_mm', 7, 1);
            $table->decimal('height_mm', 7, 1);
            $table->decimal('bleed_mm', 4, 1)->default(0);
            $table->decimal('margin_mm', 4, 1)->default(0);
            $table->decimal('corner_radius_mm', 5, 1)->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('designer_template_product', static function (Blueprint $table): void {
            $table->foreignId('template_id')->constrained('designer_templates')->cascadeOnDelete();
            $table->foreignId('product_id')->unique()->constrained('shop_products')->cascadeOnDelete();
        });

        Schema::create('designer_symbols', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('category')->nullable();
            // Bereinigtes SVG.
            $table->mediumText('svg');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('designer_designs', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('template_id')->constrained('designer_templates')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('shop_products')->cascadeOnDelete();
            $table->foreignId('size_id')->nullable()->constrained('designer_template_sizes')->nullOnDelete();
            $table->string('channel_key', 32);
            // Eigentümer: Kundenkonto oder Sitzungsschlüssel (Gast).
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('owner_token', 64)->nullable()->index();
            $table->json('document');
            $table->timestamp('locked_at')->nullable();
            $table->unsignedBigInteger('order_item_id')->nullable()->index();
            $table->unsignedBigInteger('copied_from_id')->nullable();
            $table->timestamps();
        });

        Schema::create('designer_assets', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('owner_token', 64)->nullable()->index();
            $table->string('disk', 32);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamp('rights_confirmed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('designer_assets');
        Schema::dropIfExists('designer_designs');
        Schema::dropIfExists('designer_symbols');
        Schema::dropIfExists('designer_template_product');
        Schema::dropIfExists('designer_template_sizes');
        Schema::dropIfExists('designer_templates');
    }
};

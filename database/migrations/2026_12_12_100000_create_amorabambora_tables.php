<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        /* ---------- Sitio ---------- */

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('description', 500)->nullable();
            $table->string('image')->nullable();
            $table->string('button_text', 60)->nullable();
            $table->string('button_url')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('about_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('text')->nullable();
            $table->text('mission')->nullable();
            $table->text('vision')->nullable();
            $table->text('objectives')->nullable();
            $table->timestamps();
        });

        Schema::create('about_page_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('about_page_id')->constrained()->cascadeOnDelete();
            $table->string('image');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        /* ---------- Catálogo ---------- */

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20)->index(); // hotel | grooming | daycare
            $table->string('name');
            $table->string('description', 1000)->nullable();
            $table->string('image')->nullable();
            $table->unsignedTinyInteger('sessions')->default(1); // visitas que incluye (paquetes de guardería)
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('service_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('size', 10);
            $table->boolean('long_hair')->default(false);
            $table->decimal('price', 10, 2);
            $table->unique(['service_id', 'size', 'long_hair']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('category', 60)->index();
            $table->string('name');
            $table->string('sku', 60)->nullable()->unique();
            $table->string('description', 1000)->nullable();
            $table->string('image')->nullable();
            $table->decimal('price', 10, 2);
            $table->boolean('track_stock')->default(true);
            $table->integer('stock')->default(0);
            $table->unsignedInteger('min_stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->string('image')->nullable();
            $table->string('type', 10)->default('percent'); // percent | fixed
            $table->decimal('value', 10, 2);
            $table->string('scope', 12)->default('all'); // all | category | service | product
            $table->string('category', 60)->nullable();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_quantity')->default(1); // noches, citas o piezas
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_site')->default(true);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('type', 10)->default('percent');
            $table->decimal('value', 10, 2);
            $table->decimal('min_total', 10, 2)->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        /* ---------- Clientes ---------- */

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('pets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('breed', 80)->nullable();
            $table->string('size', 10);
            $table->boolean('long_hair')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        /* ---------- Reservaciones ---------- */

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('token', 40)->unique();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10)->default('web'); // web | admin
            $table->string('status', 15)->default('pending')->index();
            $table->string('contact_name');
            $table->string('contact_phone', 30);
            $table->string('contact_email')->nullable();
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->decimal('coupon_discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('stock_applied')->default(false);
            $table->boolean('needs_attention')->default(false);
            $table->date('starts_on')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 60)->nullable();
            $table->string('description');
            $table->string('pet_name', 80)->nullable();
            $table->string('size', 10)->nullable();
            $table->boolean('long_hair')->default(false);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->string('offer_name')->nullable();
            $table->decimal('total', 10, 2);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('arrival_time', 5)->nullable(); // hotel: hora a la que llega
            $table->timestamps();
        });

        // Un renglón por noche de hotel, día de guardería o cita de estética: de aquí sale el cupo.
        Schema::create('reservation_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_item_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->date('date');
            $table->string('time', 5)->nullable();
            $table->index(['category', 'date', 'time']);
        });

        /* ---------- Punto de venta ---------- */

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('pending')->index(); // pending | completed | cancelled
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->decimal('coupon_discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->string('offer_name')->nullable();
            $table->decimal('total', 10, 2);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained();
            $table->foreignId('sale_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 15); // point | cash | transfer | mercadopago | free
            $table->string('status', 15)->default('pending')->index(); // pending | approved | cancelled | refunded
            $table->decimal('amount', 10, 2);
            $table->string('external_reference', 64)->unique();
            $table->string('mp_order_id')->nullable()->index();
            $table->string('mp_payment_id')->nullable()->index();
            $table->string('detail', 120)->nullable();
            $table->string('checkout_url', 500)->nullable();
            $table->dateTime('paid_at')->nullable()->index();
            $table->dateTime('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 12); // entry | adjust | waste | sale | return
            $table->integer('quantity');
            $table->integer('stock_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'payments', 'sale_items', 'sales', 'reservation_slots', 'reservation_items',
            'reservations', 'pets', 'customers', 'coupons', 'offers', 'products', 'service_prices', 'services',
            'about_page_images', 'about_pages', 'banners', 'notifications', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

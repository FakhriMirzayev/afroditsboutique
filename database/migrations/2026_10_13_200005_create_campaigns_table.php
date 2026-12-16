<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A holiday campaign. Deleting one archives it (soft delete): its runs and
    // messages stay as history.
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('holiday_id')->constrained()->restrictOnDelete();
            $table->foreignId('message_template_id')->nullable()->constrained()->restrictOnDelete();
            // Values for the template variables the campaign fills in.
            $table->json('variables')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('link_url', 500)->nullable();
            $table->unsignedTinyInteger('days_before');
            // HH:MM, Baku time.
            $table->string('send_time', 5);
            $table->boolean('repeats_yearly');
            $table->string('audience_type', 30);
            $table->json('audience_filters')->nullable();
            $table->string('status', 20)->index();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('activated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};

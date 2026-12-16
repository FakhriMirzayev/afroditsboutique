<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Copies of the WhatsApp message templates (Meta approves every template).
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('language', 10);
            $table->string('category', 20);
            // campaign | reminder: which variables the template may use.
            $table->string('purpose', 20);
            $table->string('status', 20)->index();
            $table->string('meta_template_id', 40)->nullable()->index();
            $table->string('header_type', 10);
            $table->string('header_text', 60)->nullable();
            // Example image Meta reviews an image header with.
            $table->string('header_example_path', 255)->nullable();
            $table->text('body');
            $table->string('footer', 60)->nullable();
            $table->json('buttons')->nullable();
            // {"1": {"source": ..., "example": ..., "fallback": ...}, ...}
            $table->json('variables')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('status_updated_at')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['name', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};

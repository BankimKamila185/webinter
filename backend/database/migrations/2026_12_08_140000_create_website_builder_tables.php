<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('business_name');
            $table->string('city');
            $table->string('state')->nullable();
            $table->string('country')->default('India');
            $table->string('category');
            $table->text('description')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 40);
            $table->string('source_url', 2048)->nullable();
            $table->string('file_path', 500)->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->longText('extracted_text')->nullable();
            $table->string('processing_status', 40)->default('pending');
            $table->string('status_message', 500)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'source_type']);
        });

        Schema::create('extracted_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('sources')->nullOnDelete();
            $table->string('fact_key', 80);
            $table->text('fact_value');
            $table->string('extraction_method', 60)->default('manual');
            $table->string('verification_status', 30)->default('unverified');
            $table->decimal('confidence', 4, 2)->default(0.75);
            $table->timestamps();

            $table->index(['business_id', 'fact_key']);
            $table->index(['business_id', 'verification_status']);
        });

        Schema::create('research_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('candidate_name');
            $table->string('city')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('category')->nullable();
            $table->string('domain')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->text('snippet')->nullable();
            $table->decimal('match_score', 4, 2)->default(0.50);
            $table->string('selection_status', 30)->default('pending');
            $table->timestamps();

            $table->index(['business_id', 'selection_status']);
        });

        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('website_name');
            $table->string('slug')->unique();
            $table->string('theme', 40)->default('modern');
            $table->string('status', 30)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });

        Schema::create('website_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('section_type', 40);
            $table->string('section_title');
            $table->json('content_json');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['website_id', 'position']);
        });

        Schema::create('website_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('snapshot_json');
            $table->timestamps();

            $table->index(['website_id', 'version_number']);
        });

        Schema::create('ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('website_sections')->nullOnDelete();
            $table->string('prompt_summary', 500);
            $table->string('generation_status', 30)->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['website_id', 'generation_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generations');
        Schema::dropIfExists('website_versions');
        Schema::dropIfExists('website_sections');
        Schema::dropIfExists('websites');
        Schema::dropIfExists('research_candidates');
        Schema::dropIfExists('extracted_facts');
        Schema::dropIfExists('sources');
        Schema::dropIfExists('businesses');
    }
};

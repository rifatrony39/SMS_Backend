<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 40)->default('general');
            $table->date('notice_date');
            $table->text('summary')->nullable();
            $table->string('pdf_url')->nullable();
            $table->boolean('published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'published', 'notice_date']);
        });

        Schema::create('website_news_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('type', 20)->default('news'); // news | event
            $table->string('title');
            $table->date('event_date');
            $table->string('location')->nullable();
            $table->boolean('featured')->default(false);
            $table->string('image_url')->nullable();
            $table->text('summary')->nullable();
            $table->longText('details')->nullable();
            $table->boolean('published')->default(true);
            $table->timestamps();

            $table->index(['school_id', 'published', 'event_date']);
        });

        Schema::create('website_gallery_albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('title');
            $table->string('event_name')->nullable();
            $table->date('album_date')->nullable();
            $table->string('cover_url')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'album_date']);
        });

        Schema::create('website_gallery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('album_id')->nullable()->constrained('website_gallery_albums')->nullOnDelete();
            $table->string('type', 20)->default('image'); // image | video
            $table->string('title');
            $table->string('url');
            $table->timestamps();

            $table->index(['school_id', 'album_id']);
        });

        Schema::create('online_admission_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('tracking_code', 40)->unique();
            $table->string('student_name');
            $table->string('guardian_name');
            $table->string('phone', 30);
            $table->string('target_class', 60);
            $table->string('previous_school')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('status', 30)->default('pending'); // pending | reviewing | approved | rejected
            $table->text('remarks')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });

        Schema::create('contact_inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('subject')->nullable();
            $table->text('message');
            $table->string('status', 30)->default('new'); // new | read | resolved
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_inquiries');
        Schema::dropIfExists('online_admission_applications');
        Schema::dropIfExists('website_gallery_items');
        Schema::dropIfExists('website_gallery_albums');
        Schema::dropIfExists('website_news_events');
        Schema::dropIfExists('website_notices');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->string('established_year', 10)->nullable()->after('board');
            $table->string('institution_type')->nullable()->after('established_year');
            $table->string('division')->nullable()->after('institution_type');
            $table->string('district')->nullable()->after('division');
            $table->string('upazila')->nullable()->after('district');
            $table->string('post_code', 20)->nullable()->after('upazila');
            $table->string('hotline_phone', 30)->nullable()->after('phone');
            $table->string('website_url')->nullable()->after('hotline_phone');
            $table->jsonb('working_days')->nullable()->after('settings');
        });

        Schema::create('school_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('days')->default(1);
            $table->string('type')->default('Institutional');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_holidays');

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn([
                'established_year',
                'institution_type',
                'division',
                'district',
                'upazila',
                'post_code',
                'hotline_phone',
                'website_url',
                'working_days',
            ]);
        });
    }
};

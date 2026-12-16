<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->string('username', 80)->unique();
            $table->string('password');
            $table->enum('account_type', ['client', 'internal']);
            $table->enum('account_mode', ['individual', 'shared'])->nullable();
            $table->enum('internal_role', ['administrator', 'project_manager', 'developer'])->nullable();
            $table->enum('preferred_locale', ['es', 'en'])->default('es');
            $table->boolean('is_active')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('organization_members', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['organization_id', 'user_id']);
        });
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained();
            $table->string('name', 150);
            $table->string('identifier', 70)->unique();
            $table->string('prefix', 12)->unique();
            $table->string('color', 12)->default('blue');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('developer_priority')->default(false);
            $table->unsignedBigInteger('next_ticket_number')->default(1);
            $table->timestamps();
        });
        Schema::create('project_members', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'user_id']);
        });
        foreach (['project_modules', 'project_versions', 'ticket_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                $table->string('name', 100);
                $table->unique(['project_id', 'name']);
            });
        }
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->unsignedBigInteger('sequence');
            $table->string('ticket_number', 38);
            $table->foreignId('reporter_id')->constrained('users');
            $table->string('reporter_display_name', 100)->nullable();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->foreignId('module_id')->nullable()->constrained('project_modules')->nullOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('project_versions')->nullOnDelete();
            $table->foreignId('related_ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->text('internal_description')->nullable();
            $table->enum('request_type', ['problem', 'question', 'change']);
            $table->json('additional_details')->nullable();
            $table->json('environment')->nullable();
            $table->enum('priority', ['critical', 'high', 'medium', 'low'])->default('medium');
            $table->string('status', 24)->default('submitted');
            $table->text('resolution_notes')->nullable();
            $table->date('target_date')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('public_activity_at');
            $table->timestamps();
            $table->unique(['project_id', 'sequence']);
            $table->unique(['project_id', 'ticket_number']);
            $table->index(['project_id', 'status', 'updated_at']);
            $table->index(['project_id', 'public_activity_at']);
        });
        Schema::create('ticket_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users');
            $table->string('author_display_name', 100)->nullable();
            $table->text('body');
            $table->enum('visibility', ['public', 'internal']);
            $table->timestamp('created_at');
        });
        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_id')->nullable()->constrained('ticket_comments')->cascadeOnDelete();
            $table->foreignId('uploader_id')->constrained('users');
            $table->enum('visibility', ['public', 'internal']);
            $table->string('original_name');
            $table->string('path')->unique();
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at');
        });
        Schema::create('ticket_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('event', 40);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('explanation')->nullable();
            $table->json('details')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamp('created_at');
        });
        Schema::create('ticket_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users');
            $table->timestamp('created_at');
        });
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->unique(['project_id', 'name']);
        });
        Schema::create('ticket_tags', function (Blueprint $table) {
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->primary(['tag_id', 'ticket_id']);
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'read_at', 'created_at']);
        });
        Schema::create('user_invitations', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
        });
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 190)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 80);
            $table->json('data')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value');
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration')->index();
        });
        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration')->index();
        });
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach ([
            'failed_jobs', 'jobs', 'cache_locks', 'cache', 'sessions', 'settings', 'audit_logs',
            'password_reset_tokens', 'user_invitations', 'notifications', 'ticket_tags', 'tags',
            'ticket_assignments', 'ticket_history', 'ticket_attachments', 'ticket_comments', 'tickets',
            'ticket_categories', 'project_versions', 'project_modules', 'project_members', 'projects',
            'organization_members', 'organizations', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

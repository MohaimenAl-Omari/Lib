<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $usesGeneratedIndexes = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('role')->default('student');
            $table->string('oidc_subject')->nullable()->unique();
        });

        Schema::create('titles', function (Blueprint $table) {
            $table->id();
            $table->string('title')->index();
            $table->string('author');
            $table->string('subject')->index();
            $table->string('isbn')->nullable()->unique();
            $table->string('type')->index();
        });

        Schema::create('copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('title_id')->constrained()->index();
            $table->string('barcode')->unique();
            $table->dateTime('withdrawn_at')->nullable();
        });

        Schema::create('loan_rules', function (Blueprint $table) {
            $table->id();
            $table->string('role');
            $table->string('type');
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('renewals');
            $table->unsignedSmallInteger('max_open');
            $table->unsignedInteger('fine_fils');
            $table->unique(['role', 'type']);
        });

        Schema::create('loans', function (Blueprint $table) use ($usesGeneratedIndexes) {
            $table->id();
            $table->foreignId('copy_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('borrowed_at')->index();
            $table->dateTime('due_at')->index();
            $table->dateTime('returned_at')->nullable()->index();
            $table->unsignedSmallInteger('renewals')->default(0);
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('max_renewals');
            $table->unsignedInteger('fine_fils');
            $table->index(['user_id', 'returned_at']);
            if ($usesGeneratedIndexes) {
                $table->unsignedBigInteger('open_copy_guard')->nullable()
                    ->virtualAs('CASE WHEN returned_at IS NULL THEN copy_id END');
                $table->unique('open_copy_guard', 'loans_one_open_per_copy');
            }
        });

        if (! $usesGeneratedIndexes) {
            DB::statement('CREATE UNIQUE INDEX loans_one_open_per_copy ON loans (copy_id) WHERE returned_at IS NULL');
        }

        Schema::create('holds', function (Blueprint $table) use ($usesGeneratedIndexes) {
            $table->id();
            $table->foreignId('title_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('copy_id')->nullable()->constrained();
            $table->string('status')->default('waiting');
            $table->dateTime('created_at')->index();
            $table->dateTime('ready_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->index(['title_id', 'status', 'id']);
            $table->index(['status', 'expires_at']);
            if ($usesGeneratedIndexes) {
                $table->unsignedBigInteger('active_user_guard')->nullable()
                    ->virtualAs("CASE WHEN status IN ('waiting', 'ready') THEN user_id END");
                $table->unsignedBigInteger('ready_copy_guard')->nullable()
                    ->virtualAs("CASE WHEN status = 'ready' THEN copy_id END");
                $table->unique(['title_id', 'active_user_guard'], 'holds_one_active_per_title');
                $table->unique('ready_copy_guard', 'holds_one_ready_per_copy');
            }
        });

        if (! $usesGeneratedIndexes) {
            DB::statement("CREATE UNIQUE INDEX holds_one_active_per_title ON holds (title_id, user_id) WHERE status IN ('waiting', 'ready')");
            DB::statement("CREATE UNIQUE INDEX holds_one_ready_per_copy ON holds (copy_id) WHERE status = 'ready'");
        }

        Schema::create('fines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('assessed_fils');
            $table->unsignedInteger('settled_fils')->default(0);
        });

        Schema::create('fine_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->unsignedInteger('amount_fils');
            $table->string('reason');
            $table->dateTime('created_at');
        });

        Schema::create('audit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('entity');
            $table->unsignedBigInteger('entity_id');
            $table->json('details');
            $table->dateTime('created_at')->index();
        });

        Schema::create('library_notices', function (Blueprint $table) {
            $table->id();
            $table->string('event_key')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject');
            $table->string('message');
            $table->dateTime('sent_at')->nullable()->index();
            $table->dateTime('created_at');
        });

        Schema::create('equipment_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('copy_id')->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->index(['copy_id', 'starts_on', 'ends_on']);
        });

        Schema::create('reading_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('share_token', 64)->nullable()->unique();
        });

        Schema::create('reading_list_titles', function (Blueprint $table) {
            $table->foreignId('reading_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('title_id')->constrained()->cascadeOnDelete();
            $table->primary(['reading_list_id', 'title_id']);
        });

        DB::table('loan_rules')->insert([
            ['role' => 'student', 'type' => 'book', 'days' => 14, 'renewals' => 3, 'max_open' => 5, 'fine_fils' => 250],
            ['role' => 'staff', 'type' => 'book', 'days' => 28, 'renewals' => 3, 'max_open' => 10, 'fine_fils' => 200],
            ['role' => 'staff', 'type' => 'equipment', 'days' => 7, 'renewals' => 1, 'max_open' => 2, 'fine_fils' => 1000],
        ]);
    }

    public function down(): void
    {
        foreach (['reading_list_titles', 'reading_lists', 'equipment_reservations', 'library_notices', 'audit_entries', 'fine_transactions', 'fines', 'holds', 'loans', 'loan_rules', 'copies', 'titles'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['oidc_subject']);
            $table->dropColumn(['role', 'oidc_subject']);
        });
    }
};

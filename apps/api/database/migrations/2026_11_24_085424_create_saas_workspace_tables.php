
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();

            // Public-facing identifier
            $table->ulid('public_id')->unique();

            // Workspace details
            $table->string('name', 160);
            $table->string('slug', 160)->unique();

            // Account ownership
            $table->foreignId('owner_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Workspace configuration
            $table->string('timezone', 64)
                ->default('UTC');

            $table->string('status', 24)
                ->default('active');

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });

        Schema::create('workspace_members', function (Blueprint $table) {
            $table->id();

            $table->foreignId('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('role', 32)
                ->default('member');

            $table->string('status', 24)
                ->default('active');

            $table->timestamp('joined_at')->nullable();

            $table->timestamps();

            // A user may belong to a workspace only once.
            $table->unique([
                'workspace_id',
                'user_id',
            ]);

            $table->index([
                'workspace_id',
                'status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_members');
        Schema::dropIfExists('workspaces');
    }
};

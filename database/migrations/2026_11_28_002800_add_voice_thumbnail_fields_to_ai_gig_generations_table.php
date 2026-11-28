<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_gig_generations', function (Blueprint $table): void {
            $table->text('voice_transcript')->nullable()->after('preferences');
            $table->string('voice_locale', 16)->nullable()->after('voice_transcript');
            $table->string('image_provider', 32)->default('openrouter_ai')->after('image_model_used');
            $table->json('art_direction')->nullable()->after('cover_prompt');
            $table->json('cover_history')->nullable()->after('art_direction');
            $table->text('image_error')->nullable()->after('error_message');
        });

        // Mark historical built_in_studio covers accurately
        DB::table('ai_gig_generations')
            ->where('image_model_used', 'built_in_studio')
            ->update(['image_provider' => 'studio_fallback']);

        // Automatically upgrade any existing Phase 26 platform setting stuck on static GD built_in_studio
        // to the lowest-cost real OpenRouter AI image model + automatic fallback model.
        $row = DB::table('platform_settings')->where('key', 'ai_agent_settings')->first();
        if ($row !== null && is_string($row->value)) {
            $decoded = json_decode($row->value, true);
            if (is_array($decoded)) {
                $changed = false;
                if (($decoded['image_model'] ?? 'built_in_studio') === 'built_in_studio') {
                    $decoded['image_model'] = 'black-forest-labs/flux.2-klein-4b';
                    $changed = true;
                }
                if (empty($decoded['fallback_image_model'])) {
                    $decoded['fallback_image_model'] = 'google/gemini-2.5-flash-image';
                    $changed = true;
                }
                if (! isset($decoded['daily_image_limit_per_seller'])) {
                    $decoded['daily_image_limit_per_seller'] = 20;
                    $changed = true;
                }
                if ($changed) {
                    DB::table('platform_settings')
                        ->where('key', 'ai_agent_settings')
                        ->update([
                            'value' => json_encode($decoded),
                            'updated_at' => now(),
                        ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('ai_gig_generations', function (Blueprint $table): void {
            $table->dropColumn([
                'voice_transcript',
                'voice_locale',
                'image_provider',
                'art_direction',
                'cover_history',
                'image_error',
            ]);
        });
    }
};

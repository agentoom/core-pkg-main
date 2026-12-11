<?php

namespace Agentoom\Core\Tests\Feature\V2;

use Agentoom\Core\Models\Pipeline;
use Agentoom\Core\Models\PipelineStep;
use Agentoom\Core\Models\Provider;
use Agentoom\Core\Models\ProviderModel;
use Agentoom\Core\Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PipelineDecisionStepTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pipelines.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pipelines.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pipelines.edit', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['pipelines.view', 'pipelines.create', 'pipelines.edit']);
    }

    public function test_create_pipeline_page_provides_decision_models(): void
    {
        $provider = Provider::create(['name' => 'openrouter', 'api_key' => 'test-key', 'is_active' => true]);
        ProviderModel::create([
            'provider_id' => $provider->id,
            'model_name' => 'typesafe/jev-router',
            'model_features' => ['architecture' => ['output_modalities' => ['decisions']]],
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.pipelines.create'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/V2/PipelineCreateEdit')
            ->has('decisionModels')
        );
    }

    public function test_save_pipeline_stores_decision_step(): void
    {
        $payload = [
            'name' => 'Decision Pipeline',
            'type' => 'standard',
            'is_active' => 1,
            'allow_memory_analysis' => 0,
            'concurrency_lock' => 0,
            'steps' => [
                [
                    'type' => 'decision',
                    'name' => 'Gate Evaluation',
                    'model' => 'typesafe/jev-router',
                    'order' => 0,
                    'decision_config' => [
                        'instructions' => 'Is this request an escalation?',
                        'question_type' => 'noul',
                        'confidence_threshold' => 0.85,
                        'provider_id' => '',
                    ],
                    'is_active' => true,
                ],
            ],
            'variables' => [],
        ];

        $response = $this->actingAs($this->user)->post(route('admin.pipelines.store'), $payload);

        $response->assertRedirect();

        $pipeline = Pipeline::where('name', 'Decision Pipeline')->first();
        $this->assertNotNull($pipeline);

        $step = PipelineStep::where('pipeline_id', $pipeline->id)->first();
        $this->assertNotNull($step);
        $this->assertEquals('decision', $step->step_type);
        $this->assertEquals('typesafe/jev-router', $step->model);
        $this->assertEquals('Is this request an escalation?', $step->decision_config['instructions']);
        $this->assertEquals(0.85, $step->decision_config['confidence_threshold']);
    }

    public function test_edit_pipeline_loads_decision_step(): void
    {
        $pipeline = Pipeline::factory()->create(['name' => 'Existing Pipeline']);
        PipelineStep::create([
            'pipeline_id' => $pipeline->id,
            'order' => 0,
            'step_type' => 'decision',
            'model' => 'typesafe/jev-router',
            'name' => 'Gate Step',
            'decision_config' => [
                'instructions' => 'Check classification',
                'question_type' => 'noul',
                'confidence_threshold' => 0.90,
            ],
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.pipelines.edit', $pipeline));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/V2/PipelineCreateEdit')
            ->where('steps.0.type', 'decision')
            ->where('steps.0.model', 'typesafe/jev-router')
            ->where('steps.0.decision_config.instructions', 'Check classification')
        );
    }
}

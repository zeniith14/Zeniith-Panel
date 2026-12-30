<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Recruitment\Models\JobApplication;
use Modules\Recruitment\Models\JobPosition;
use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_application_reaches_the_pipeline_and_can_be_erased(): void
    {
        Storage::fake('local');
        config(['documents.disk' => 'local']);
        $hr = User::factory()->create(['role' => 'root']);
        $this->actingAs($hr)->post(route('recruitment.positions.store'), ['title' => 'Tecnico di prova'])->assertSessionHasNoErrors();
        $position = JobPosition::query()->sole();
        auth()->logout();

        $this->get(route('careers.show', $position->slug))->assertNotFound();
        $position->update(['is_published' => true]);
        $form = ['name' => 'Luca Prova', 'email' => 'luca@example.test', 'consent' => '1', 'cv' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')];
        $this->post(route('careers.apply', $position->slug), ['website' => 'spam'] + $form)->assertSessionHasErrors('website');
        $this->post(route('careers.apply', $position->slug), array_diff_key($form, ['consent' => true]))->assertSessionHasErrors('consent');
        $this->post(route('careers.apply', $position->slug), $form)->assertSessionHasNoErrors();
        $application = JobApplication::query()->sole();
        Storage::disk('local')->assertExists($application->cv_path);
        $this->get(route('recruitment.cv', $application->id))->assertRedirect();

        $this->actingAs(User::factory()->create())->get(route('recruitment.cv', $application->id))->assertForbidden();
        $this->actingAs($hr)->put(route('recruitment.applications.update', $application->id), ['stage' => 'interview', 'rating' => 2])->assertSessionHasNoErrors();
        $this->get(route('recruitment.index'))->assertOk()->assertSee('Luca Prova');
        $this->delete(route('recruitment.applications.destroy', $application->id));
        Storage::disk('local')->assertMissing($application->cv_path);
        $this->assertSame(0, JobApplication::query()->count());
    }

    public function test_a_colleague_refers_someone_and_sees_only_their_referrals(): void
    {
        $position = JobPosition::query()->create(['title' => 'Aperta', 'slug' => 'aperta', 'is_published' => true]);
        $worker = User::factory()->create();
        $worker->givePermissionTo('recruitment.refer');
        $data = ['job_position_id' => $position->id, 'name' => 'Nina Prova', 'email' => 'nina@example.test'];
        $this->actingAs($worker)->post(route('referrals.store'), $data)->assertSessionHasErrors('consent');
        $this->post(route('referrals.store'), $data + ['consent' => 1])->assertSessionHasNoErrors();
        $this->get(route('referrals.index'))->assertOk()->assertSee('Nina Prova');
        $this->get(route('recruitment.index'))->assertForbidden();
    }
}

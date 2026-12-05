<?php

namespace Tests\Feature\API\v1;

use App\Models\Group;
use App\Models\Protocol;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

/**
 * API v1 – Themen und Protokolle (/api/v1/themes), nur lesend, nur eigene Gruppen.
 */
class ThemeApiTest extends ApiTestCase
{
    private Group $hort;

    private User $ich;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        Permission::findOrCreate('view paed diary', 'web');
        $this->ich = User::factory()->create();
        $this->ich->givePermissionTo('view paed diary');
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->hort = Group::factory()->create(['name' => 'Hort', 'protected' => 1]);
        $this->hort->users()->attach($this->ich->id);
    }

    private function als(User $user): void
    {
        Sanctum::actingAs($user->fresh(), ['paed-app']);
    }

    public function test_ohne_app_zugang_403(): void
    {
        $ohne = User::factory()->create();
        $this->hort->users()->attach($ohne->id);
        $this->als($ohne);

        $this->getJson(self::API.'/themes')->assertForbidden();
    }

    public function test_liste_zeigt_nur_themen_der_eigenen_gruppen(): void
    {
        $eigenes = Theme::factory()->create(['group_id' => $this->hort->id, 'theme' => 'Kinderschutzkonzept']);
        $fremd = Theme::factory()->create(['group_id' => Group::factory()->create(['protected' => 1])->id]);
        $this->als($this->ich);

        $ids = collect($this->getJson(self::API.'/themes')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($eigenes->id));
        $this->assertFalse($ids->contains($fremd->id));
    }

    public function test_suche_findet_auch_protokolltext(): void
    {
        $thema = Theme::factory()->create(['group_id' => $this->hort->id, 'theme' => 'Teamsitzung', 'information' => 'Allgemeines']);
        Protocol::factory()->create(['theme_id' => $thema->id, 'protocol' => '<p>Verhaltensampel zum Kinderschutz besprochen</p>']);
        Theme::factory()->create(['group_id' => $this->hort->id, 'theme' => 'Ausflug', 'information' => 'Zoo']);
        $this->als($this->ich);

        $daten = $this->getJson(self::API.'/themes?search=Kinderschutz')->assertOk()->json('data');

        $this->assertCount(1, $daten);
        $this->assertSame($thema->id, $daten[0]['id']);
        $this->assertSame(1, $daten[0]['protocols_count']);
    }

    public function test_detail_liefert_protokolle_als_klartext(): void
    {
        $thema = Theme::factory()->create(['group_id' => $this->hort->id]);
        Protocol::factory()->create(['theme_id' => $thema->id, 'protocol' => '<p>Erster Punkt</p><script>x()</script>']);
        $this->als($this->ich);

        $this->getJson(self::API.'/themes/'.$thema->id)
            ->assertOk()
            ->assertJsonPath('data.id', $thema->id)
            ->assertJsonCount(1, 'data.protocols')
            ->assertJsonPath('data.protocols.0.text', 'Erster Punkt');
    }

    public function test_detail_fremder_gruppe_404(): void
    {
        $fremd = Theme::factory()->create(['group_id' => Group::factory()->create(['protected' => 1])->id]);
        $this->als($this->ich);

        $this->getJson(self::API.'/themes/'.$fremd->id)->assertNotFound();
    }

    public function test_group_filter_fremder_gruppe_404(): void
    {
        $fremd = Group::factory()->create(['protected' => 1]);
        $this->als($this->ich);

        $this->getJson(self::API.'/themes?group_id='.$fremd->id)->assertNotFound();
    }
}

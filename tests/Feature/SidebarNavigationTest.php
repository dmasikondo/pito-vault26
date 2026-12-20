<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_sidebar_collapses_on_desktop_and_opens_as_a_drawer_on_phones(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="app-sidebar"', false)
            ->assertSee('collapsible="true"', false)
            ->assertSee('data-flux-sidebar-collapse', false)
            ->assertSee('aria-controls="app-sidebar"', false)
            ->assertSee('data-label-collapse="Collapse sidebar"', false);
    }

    public function test_section_headings_stay_and_an_investigator_sees_only_their_own_links(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Platform', 'Dashboard', 'Notifications', 'Cases', 'My Cases', 'Metrics'])
            ->assertSee('href="'.route('staff.reports.index').'"', false)
            ->assertDontSee('href="'.route('staff.users.index').'"', false)
            ->assertDontSee('href="'.route('staff.teams.index').'"', false)
            ->assertDontSee('href="'.route('staff.integrity').'"', false);
    }

    public function test_an_admin_sees_every_case_and_staff_management_link(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['All Reports', 'Metrics', 'Staff', 'Teams', 'Integrity'])
            ->assertSee('href="'.route('staff.users.index').'"', false)
            ->assertSee('href="'.route('staff.teams.index').'"', false)
            ->assertSee('href="'.route('staff.integrity').'"', false);
    }
}

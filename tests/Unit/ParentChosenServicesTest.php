<?php

namespace Tests\Unit;

use App\Models\Business;
use App\Models\ParentGuardian;
use App\Support\OrganisationPackage;
use Tests\TestCase;

class ParentChosenServicesTest extends TestCase
{
    private function parent(?array $chosen, bool $hasChosen = true): ParentGuardian
    {
        $parent = new ParentGuardian;
        $parent->chosen_services = $chosen;
        $parent->services_chosen_at = $hasChosen ? now() : null;

        return $parent;
    }

    private function business(string $package, array $services = []): Business
    {
        $business = new Business;
        $business->package = $package;
        $business->package_services = $services;

        return $business;
    }

    public function test_parent_who_has_not_chosen_sees_only_clinics(): void
    {
        $parent = $this->parent(null, false);

        $this->assertSame(['clinics'], OrganisationPackage::enabledServicesForParent($this->business('free'), $parent));
        $this->assertSame(['clinics'], OrganisationPackage::enabledServicesForParent(null, $parent));
    }

    public function test_parent_sees_only_what_they_chose_on_a_free_package(): void
    {
        $parent = $this->parent(['kids_events', 'adverts']);

        $this->assertSame(
            ['clinics', 'kids_events', 'adverts'],
            OrganisationPackage::enabledServicesForParent($this->business('free'), $parent),
        );
    }

    public function test_parent_cannot_see_a_service_their_package_leaves_out(): void
    {
        $parent = $this->parent(['kids_events', 'adverts']);
        $silver = $this->business('silver', ['kids_events']);

        $this->assertSame(['clinics', 'kids_events'], OrganisationPackage::enabledServicesForParent($silver, $parent));
        $this->assertFalse(OrganisationPackage::parentAllows($silver, $parent, 'adverts'));
    }

    public function test_choosing_nothing_still_keeps_clinics_and_drops_unknown_keys(): void
    {
        $parent = $this->parent(['made_up']);

        $this->assertSame(['clinics'], OrganisationPackage::parentChoice($parent));
    }

    public function test_package_payload_is_filtered_only_when_a_parent_is_given(): void
    {
        $business = $this->business('free');
        $parent = $this->parent(['parent_corner']);

        $this->assertCount(count(OrganisationPackage::SERVICES), $business->packagePayload()['community_services']);
        $this->assertSame(['clinics', 'parent_corner'], $business->packagePayload($parent)['community_services']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Models\Country;
use App\Models\BusinessCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Mail\BusinessAdminWelcomeEmail;
use App\Mail\BusinessWelcomeEmail;
use App\Mail\NewBusinessRegisteredMail;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BusinessRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_registration_form_can_be_rendered()
    {
        $response = $this->get('/business/register');

        $response->assertStatus(200);
        $response->assertSee('Register Your Business');
    }

    public function test_business_can_be_registered_with_valid_data()
    {
        Mail::fake();

        // Create a business category first
        $category = BusinessCategory::factory()->create();
        $country = Country::create([
            'name' => 'Test Country',
            'currency_code' => 'TST',
            'currency_name' => 'Test Currency',
            'exchange_rate' => 1,
            'is_default' => true,
        ]);

        $businessData = [
            'business_name' => 'Test Business',
            'business_email' => 'business@test.com',
            'business_phone' => '+1234567890',
            'business_address' => '123 Test Street',
            'business_country_id' => $country->id,
            'business_city' => 'Test City',
            'business_category_id' => $category->id,
            
            'admin_name' => 'Admin User',
            'admin_email' => 'admin@test.com',
            'admin_password' => 'password123',
            'admin_password_confirmation' => 'password123',
            'admin_phone' => '+1234567890',
        ];

        $response = $this->post('/business/register', $businessData);

        $response->assertRedirect('/business/registration/success');
        $response->assertSessionHas('success');

        // Assert business was created
        $this->assertDatabaseHas('businesses', [
            'name' => 'Test Business',
            'email' => 'business@test.com',
        ]);

        // Assert admin user was created
        $this->assertDatabaseHas('users', [
            'name' => 'Admin User',
            'email' => 'admin@test.com',
        ]);

        // Assert admin role was created
        $business = Business::where('email', 'business@test.com')->first();
        $this->assertDatabaseHas('roles', [
            'business_id' => $business->id,
            'name' => 'Admin',
        ]);

        Mail::assertSent(BusinessWelcomeEmail::class);
        Mail::assertSent(BusinessAdminWelcomeEmail::class);
        Mail::assertSent(NewBusinessRegisteredMail::class, function (NewBusinessRegisteredMail $mail) {
            return $mail->hasTo('quisatug@gmail.com')
                && $mail->hasTo('info@quisat.com');
        });
    }

    public function test_business_registration_rejects_example_dot_com(): void
    {
        $category = BusinessCategory::factory()->create();
        $country = Country::create([
            'name' => 'Test Country',
            'currency_code' => 'TST',
            'currency_name' => 'Test Currency',
            'exchange_rate' => 1,
            'is_default' => true,
        ]);

        $response = $this->post('/business/register', [
            'business_name' => 'QA Probe i40792',
            'business_email' => 'qa-i40792@example.com',
            'business_phone' => '+256700000101',
            'business_address' => 'QA Probe Address',
            'business_country_id' => $country->id,
            'business_city' => 'Kampala',
            'business_category_id' => $category->id,
            'admin_name' => 'QA Probe Admin',
            'admin_email' => 'qa-admin-i40792@example.com',
            'admin_password' => 'password123',
            'admin_password_confirmation' => 'password123',
            'admin_phone' => '+256700000101',
        ]);

        $response->assertSessionHasErrors(['business_email', 'admin_email']);
        $this->assertDatabaseMissing('businesses', ['email' => 'qa-i40792@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'qa-admin-i40792@example.com']);
    }

    public function test_registration_notification_uses_the_new_business_when_another_church_is_logged_in()
    {
        Mail::fake();

        $category = BusinessCategory::factory()->create(['name' => "Children's Church"]);
        $country = Country::create([
            'name' => 'Uganda',
            'currency_code' => 'UGX',
            'currency_name' => 'Ugandan Shilling',
            'exchange_rate' => 1,
            'is_default' => true,
        ]);

        $existingChurch = Business::factory()->create([
            'name' => 'God loves children',
            'email' => 'churchchildren49@gmail.com',
            'phone' => '+64275214976',
            'address' => 'Makerere Kavule',
            'city' => 'Kampala',
            'country' => 'Uganda',
            'account_number' => 'KS1789142495',
            'business_category_id' => $category->id,
        ]);

        $loggedInAdmin = User::factory()->create([
            'business_id' => $existingChurch->id,
        ]);

        $response = $this->actingAs($loggedInAdmin)->post('/business/register', [
            'business_name' => 'New Hope Kids Ministry',
            'business_email' => 'newhope@kidsministry.com',
            'business_phone' => '+256700000001',
            'business_address' => 'Ntinda',
            'business_country_id' => $country->id,
            'business_city' => 'Kampala',
            'business_category_id' => $category->id,
            'admin_name' => 'KIGANDA HONEST',
            'admin_email' => 'horchildrensministry@gmail.com',
            'admin_password' => 'password123',
            'admin_password_confirmation' => 'password123',
            'admin_phone' => '+256700000002',
        ]);

        $response->assertRedirect('/business/registration/success');

        $this->assertDatabaseHas('businesses', [
            'name' => 'New Hope Kids Ministry',
            'email' => 'newhope@kidsministry.com',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'horchildrensministry@gmail.com',
            'phone' => '+256700000002',
        ]);

        Mail::assertSent(NewBusinessRegisteredMail::class, function (NewBusinessRegisteredMail $mail) {
            $html = $mail->render();

            return str_contains($html, 'New Hope Kids Ministry')
                && str_contains($html, 'newhope@kidsministry.com')
                && str_contains($html, 'KIGANDA HONEST')
                && str_contains($html, '+256700000002')
                && ! str_contains($html, 'God loves children')
                && ! str_contains($html, 'churchchildren49@gmail.com')
                && ! str_contains($html, 'KS1789142495');
        });
    }

    public function test_business_registration_validates_required_fields()
    {
        $response = $this->post('/business/register', []);

        $response->assertSessionHasErrors([
            'business_name',
            'business_email',
            'business_phone',
            'business_address',
            'business_country_id',
            'business_city',
            'business_category_id',
            'admin_name',
            'admin_email',
            'admin_password',
            'admin_phone',
        ]);
    }

    public function test_business_registration_validates_unique_emails()
    {
        // Create existing business and user
        Business::factory()->create(['email' => 'existing@business.com']);
        User::factory()->create(['email' => 'existing@user.com']);

        $category = BusinessCategory::factory()->create();
        $country = Country::create([
            'name' => 'Test Country',
            'currency_code' => 'TST',
            'currency_name' => 'Test Currency',
            'exchange_rate' => 1,
            'is_default' => true,
        ]);

        $response = $this->post('/business/register', [
            'business_name' => 'Test Business',
            'business_email' => 'existing@business.com', // Duplicate
            'business_phone' => '+1234567890',
            'business_address' => '123 Test Street',
            'business_country_id' => $country->id,
            'business_city' => 'Test City',
            'business_category_id' => $category->id,
            
            'admin_name' => 'Admin User',
            'admin_email' => 'existing@user.com', // Duplicate
            'admin_password' => 'password123',
            'admin_password_confirmation' => 'password123',
            'admin_phone' => '+1234567890',
        ]);

        $response->assertSessionHasErrors([
            'business_email',
            'admin_email',
        ]);
    }

    public function test_business_registration_success_page_can_be_rendered()
    {
        $response = $this->get('/business/registration/success');

        $response->assertStatus(200);
        $response->assertSee('Registration Successful');
    }

    public function test_soft_deleted_business_email_can_be_reused()
    {
        Mail::fake();

        $category = BusinessCategory::factory()->create();
        $country = Country::create([
            'name' => 'Test Country',
            'currency_code' => 'TST',
            'currency_name' => 'Test Currency',
            'exchange_rate' => 1,
            'is_default' => true,
        ]);

        $deletedBusiness = Business::factory()->create([
            'email' => 'reuse@business.com',
        ]);
        User::factory()->create([
            'email' => 'reuse@admin.com',
            'business_id' => $deletedBusiness->id,
        ]);

        $deletedBusiness->delete();

        $response = $this->post('/business/register', [
            'business_name' => 'New Business',
            'business_email' => 'reuse@business.com',
            'business_phone' => '+1234567890',
            'business_address' => '123 Test Street',
            'business_country_id' => $country->id,
            'business_city' => 'Test City',
            'business_category_id' => $category->id,
            'admin_name' => 'New Admin',
            'admin_email' => 'reuse@admin.com',
            'admin_password' => 'password123',
            'admin_password_confirmation' => 'password123',
            'admin_phone' => '+1234567890',
        ]);

        $response->assertRedirect('/business/registration/success');
        $this->assertDatabaseHas('businesses', [
            'email' => 'reuse@business.com',
            'name' => 'New Business',
            'deleted_at' => null,
        ]);
    }
}

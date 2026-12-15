<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WelcomePublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_form_accepts_the_limits_and_keeps_guest_data_out_of_the_next_page(): void
    {
        Mail::fake();
        $url = route('welcome', ['locale' => 'fr']);
        $input = [
            'name' => 'QA Élise Müller',
            'email' => 'qa-contact@example.test',
            'message' => 'Fußball 🏃'.str_repeat('A', 1991),
        ];
        $this->from($url)->post(route('contact.store'), [
            'name' => str_repeat('N', 101), 'email' => str_repeat('x', 151).'@example.test', 'message' => $input['message'].'x',
        ])->assertRedirect($url)->assertSessionHasErrors(['name', 'email', 'message']);
        $this->assertDatabaseCount('public_contact_requests', 0);
        $this->from($url)->post(route('contact.store'), $input)
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('public_contact_requests', 1);
        $this->assertDatabaseHas('public_contact_requests', [...$input, 'user_id' => null, 'status' => 'new']);
        $this->get($url)->assertOk()->assertHeader('Content-Language', 'fr')->assertDontSee($input['email']);
    }

    public function test_guest_welcome_page_can_be_rendered(): void
    {
        $this->get(route('welcome'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->has('canLogin')
                ->has('canRegister')
            );
    }

    public function test_contact_form_requires_valid_public_input(): void
    {
        $this->from(route('welcome'))
            ->post(route('contact.store'), [
                'name' => '',
                'email' => 'keine-mail',
                'message' => '',
            ])
            ->assertRedirect(route('welcome'))
            ->assertSessionHasErrors(['name', 'email', 'message']);
    }
}

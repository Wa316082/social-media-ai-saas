<?php

namespace Tests\Feature\Completion;

use App\Models\ContactTicket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_contact_is_persisted(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/contact', [
            'name' => 'Example Customer',
            'email' => 'person@example.test',
            'topic' => 'Billing',
            'message' => 'Please help with my latest subscription invoice.',
        ])->assertCreated();

        $this->assertDatabaseHas('contact_tickets', [
            'email' => 'person@example.test',
            'topic' => 'Billing',
        ]);
    }

    public function test_invalid_contact_cannot_claim_success(): void
    {
        $this->postJson('/api/v1/contact', [
            'name' => 'A',
            'email' => 'invalid',
            'topic' => 'Billing',
            'message' => 'short',
        ])->assertUnprocessable();

        $this->assertSame(0, ContactTicket::query()->count());
    }

    public function test_honeypot_does_not_store_spam(): void
    {
        $this->postJson('/api/v1/contact', [
            'name' => 'Example Customer',
            'email' => 'person@example.test',
            'topic' => 'Billing',
            'message' => 'A valid-looking spam form submission.',
            'website' => 'https://spam.example',
        ])->assertCreated();

        $this->assertSame(0, ContactTicket::query()->count());
    }
}

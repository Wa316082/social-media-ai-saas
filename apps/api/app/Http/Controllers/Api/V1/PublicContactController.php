<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContactTicket;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class PublicContactController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'topic' => ['required', 'string', 'max:80'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['nullable', 'string', 'max:200'], // honeypot
        ]);

        if (!empty($data['website'])) {
            // Silent spam rejection, but never insert spam content.
            return ApiResponse::success(null, 'Message received.', 201);
        }

        $ticket = ContactTicket::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'topic' => $data['topic'],
            'message' => $data['message'],
        ]);

        $supportEmail = config('socirova.support_email');

        if (is_string($supportEmail) && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::raw(
                    "Contact ticket #{$ticket->id}\nFrom: {$ticket->name} <{$ticket->email}>\n"
                    ."Topic: {$ticket->topic}\n\n{$ticket->message}",
                    fn ($mail) => $mail
                        ->to($supportEmail)
                        ->subject("Socirova contact ticket #{$ticket->id}")
                );
            } catch (Throwable $error) {
                report($error);
                // The ticket was stored; an email transport failure must
                // not erase the customer's request.
            }
        }

        return ApiResponse::success(
            ['ticket_id' => $ticket->id],
            'Your message has been received.',
            201
        );
    }
}

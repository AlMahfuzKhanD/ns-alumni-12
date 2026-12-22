<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactMessageController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:10000'],
        ]);
        $message = ContactMessage::create($data);

        return response()->json(['id' => $message->id, 'message' => 'Your message has been recorded for review.'], 201);
    }

    public function index(): JsonResponse
    {
        return response()->json(ContactMessage::orderByDesc('id')->paginate(20));
    }

    public function markRead(Request $request, ContactMessage $message): JsonResponse
    {
        $message->update(['read_at' => now()]);
        RecordActivity::add($request, 'contact_messages', 'read', null, ['message_id' => $message->id]);

        return response()->json($message);
    }
}

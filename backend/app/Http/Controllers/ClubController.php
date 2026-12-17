<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Support\Access;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * FR-07: the club's general information. Every signed-in user can view it; only the Admin edits it.
 */
class ClubController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => Club::current()->load('updatedBy:id,name')]);
    }

    public function update(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin()) {
            Access::deny('Only the club administrator can edit the club information.');
        }

        foreach (['name', 'address', 'phone', 'email', 'website'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{6,30}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'founded_year' => ['nullable', 'integer', 'min:1800', 'max:'.now()->year],
        ], [
            'name.required' => 'Enter the club name.',
            'phone.regex' => 'Enter a valid phone number: digits, spaces, dashes, brackets and an optional leading +.',
            'email.email' => 'Enter a valid email address, for example info@club.com.',
            'website.url' => 'Enter a full web address starting with http:// or https://.',
            'founded_year.integer' => 'The founding year must be a whole number, for example 1907.',
            'founded_year.min' => 'The founding year must be 1800 or later.',
            'founded_year.max' => 'The founding year cannot be in the future.',
        ]);

        $club = Club::current();

        DB::transaction(function () use ($club, $data, $request) {
            $club->fill($data);
            $changes = Audit::diff($club);
            if ($changes === []) {
                return;
            }
            $club->updated_by = $request->user()->id;
            $club->save();
            Audit::log($request->user(), 'updated', $club, 'Updated club information: '.implode(', ', array_keys($changes)).'.', $changes);
        });

        return response()->json([
            'data' => $club->fresh()->load('updatedBy:id,name'),
            'message' => 'The club information was saved.',
        ]);
    }
}

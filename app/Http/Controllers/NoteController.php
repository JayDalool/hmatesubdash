<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\Client;
use Illuminate\Http\Request;

class NoteController extends Controller
{
    public function store(Request $request, Client $client)
    {
        $data = $request->validate([
            'note' => 'required|string|max:1000',
        ]);

        $client->notes()->create([
            'note' => $data['note'],
            'user_id' => auth()->id(),
        ]);

        return back()->with('success', 'Note added.');
    }


    public function update(Request $request, Note $note)
    {
        $data = $request->validate(['note' => 'required|string|max:1000']);
        $note->update(['note' => $data['note']]);
        return back()->with('success', 'Note updated.');
    }


    public function destroy(Note $note)
    {
        $note->delete();
        return back()->with('success', 'Note deleted.');
    }
}

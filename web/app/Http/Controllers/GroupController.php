<?php

namespace App\Http\Controllers;

use App\Models\StudyGroup;
use App\Support\JoinCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $group = StudyGroup::create([
            'name' => $data['name'],
            'code' => JoinCode::generate(),
            'teacher_id' => $request->user()->id,
        ]);

        return redirect()->route('groups.show', $group)->with('status', 'Grupo creado. Comparte el código con tus alumnos.');
    }

    public function join(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:8']]);

        $group = StudyGroup::where('code', strtoupper(trim($data['code'])))->first();

        if (! $group) {
            return back()->withErrors(['code' => 'No existe un grupo con ese código.']);
        }

        $group->members()->syncWithoutDetaching([$request->user()->id]);

        return redirect()->route('groups.show', $group)->with('status', 'Te uniste al grupo.');
    }

    public function show(Request $request, StudyGroup $group)
    {
        abort_unless($group->canBeSeenBy($request->user()), 403);

        $group->load(['teacher', 'members', 'lessons' => fn ($q) => $q->latest()]);
        $canManage = $group->isManagedBy($request->user());

        return view('groups.show', compact('group', 'canManage'));
    }
}

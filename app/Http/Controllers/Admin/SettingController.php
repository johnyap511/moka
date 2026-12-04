<?php

namespace App\Http\Controllers\Admin;

use App\DataLog;
use App\Http\Controllers\Controller;
use App\OtherModel\PropertyEstimate;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /**
     * Display a listing of the resource.
     * @return \Illuminate\Http\Response
     */
    public function estimate(Request $request)
    {
        // Owner requests from the website estimate form, newest first, one tab per outcome (Sam, 4 Dec 2026).
        $tabs = [
            'new'        => PropertyEstimate::STATUS_NEW,
            'contacted'  => PropertyEstimate::STATUS_CONTACTED,
            'meeting'    => PropertyEstimate::STATUS_MEETING,
            'signed'     => PropertyEstimate::STATUS_SIGNED,
            'unsuitable' => PropertyEstimate::STATUS_NOT_SUITABLE,
        ];
        $show = $request->show === 'done' ? 'contacted' : $request->show;   // the old "Followed up" link still works
        $show = ($show === 'all' || isset($tabs[$show])) ? $show : 'new';   // opens on what still needs a call
        $estimates = PropertyEstimate::query()
            ->when($show !== 'all', fn ($q) => $q->where('status', $tabs[$show]))
            ->orderByDesc('id')->limit(300)->get();
        $byStatus = PropertyEstimate::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $counts = ['all' => (int) $byStatus->sum()];
        foreach ($tabs as $key => $status) {
            $counts[$key] = (int) ($byStatus[$status] ?? 0);
        }
        $userModel = config('auth.providers.users.model');
        $staff = $estimates->pluck('followed_up_by')->merge($estimates->pluck('outcome_by'))->filter()->unique();
        $names = $userModel::whereIn('id', $staff)->pluck('name', 'id');
        return view('admin.setting.estimate', compact('estimates', 'show', 'counts', 'names', 'tabs'));
    }

    /**
     * Save the outcome of an owner request (new, contacted, meeting set, signed, not suitable) and its note.
     */
    public function estimateOutcome(Request $request, $id)
    {
        $estimate = PropertyEstimate::findOrFail($id);
        $request->validate([
            'status' => 'required|integer|in:' . implode(',', array_keys(PropertyEstimate::OUTCOMES)),
            'note'   => 'nullable|string|max:' . PropertyEstimate::NOTE_MAX,
        ], [
            'note.max' => 'The note is too long. Keep it under ' . number_format(PropertyEstimate::NOTE_MAX) . ' characters.',
        ]);
        $estimate->setOutcome((int) $request->status, auth()->id());
        $note = trim((string) $request->note);
        $estimate->note = $note === '' ? null : $note;
        $estimate->save();
        $who = trim((string) $estimate->name) ?: 'The request';
        return back()->with('success', 'Saved. ' . $who . ' is now ' . PropertyEstimate::OUTCOMES[(int) $estimate->status]['label'] . '.');
    }

    /**
     * Mark an owner request as followed up, or put it back to new. The page's button before 4 Dec 2026;
     * kept so a page left open across the deploy still works. Followed up = Contacted.
     */
    public function estimateFollowUp(Request $request, $id)
    {
        $estimate = PropertyEstimate::findOrFail($id);
        $done = $request->boolean('done');
        $estimate->setOutcome($done ? PropertyEstimate::STATUS_CONTACTED : PropertyEstimate::STATUS_NEW, auth()->id());
        $estimate->save();
        return back()->with('success', $done ? 'Marked as contacted.' : 'Put back to new.');
    }

    /**
     * Display a listing of the resource.
     * @return \Illuminate\Http\Response
     */
    public function estimateDestroy($id)
    {
        $estimate = PropertyEstimate::find($id);
        $estimate->delete();
        return back()->with('success', 'The estimate is deleted successfully!');
    }

    /**
     * Display a listing of the resource.
     * @return \Illuminate\Http\Response
     */
    public function logs()
    {
        $logs = DataLog::limit(5000)->orderBy('id', 'desc')->get();
        // dd($logs);
        return view('admin.setting.logs', compact('logs'));
    }
}
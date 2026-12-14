<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ReadingListController extends Controller
{
    public function readingList(Request $request): Response
    {
        $list = DB::table('reading_lists')->where('user_id', $request->user()->id)->first();
        $titles = $this->listTitles($list?->id);
        $shareUrl = $list?->share_token ? route('reading.shared', $list->share_token) : null;
        $reservations = DB::table('equipment_reservations')->join('copies', 'copies.id', '=', 'copy_id')
            ->join('titles', 'titles.id', '=', 'copies.title_id')->where('equipment_reservations.user_id', $request->user()->id)
            ->select('equipment_reservations.*', 'titles.title', 'copies.barcode')->orderByDesc('starts_on')->paginate(20);

        return $this->api($request)
            ? response()->json(['titles' => $titles, 'share_url' => $shareUrl, 'reservations' => $reservations])
            : response()->view('library.reading', compact('titles', 'shareUrl', 'reservations'));
    }

    public function updateReadingList(Request $request): Response
    {
        $data = $request->validate(['action' => 'required|in:add,remove,share,revoke', 'title_id' => 'required_if:action,add,remove|integer|exists:titles,id']);
        $token = DB::transaction(function () use ($request, $data): ?string {
            $user = $request->user()->id;
            DB::table('users')->lockForUpdate()->find($user);
            DB::table('reading_lists')->insertOrIgnore(['user_id' => $user]);
            $id = DB::table('reading_lists')->where('user_id', $user)->value('id');
            $titles = DB::table('reading_list_titles');
            $token = match ($data['action']) {
                'share' => Str::random(64),
                default => null,
            };
            match ($data['action']) {
                'add' => $titles->insertOrIgnore(['reading_list_id' => $id, 'title_id' => $data['title_id']]),
                'remove' => $titles->where('reading_list_id', $id)->where('title_id', $data['title_id'])->delete(),
                default => DB::table('reading_lists')->where('id', $id)->update(['share_token' => $token]),
            };

            return $token;
        }, 5);

        return $this->written($request, ['share_url' => $token ? route('reading.shared', $token) : null], __('Reading list updated.'));
    }

    public function shared(string $token): Response
    {
        $list = DB::table('reading_lists')->where('share_token', $token)->firstOrFail();

        return response()->view('library.shared', ['titles' => $this->listTitles($list->id)])->header('Referrer-Policy', 'no-referrer');
    }

    private function listTitles(?int $id): Collection
    {
        return DB::table('reading_list_titles')->join('titles', 'titles.id', '=', 'title_id')->where('reading_list_id', $id)
            ->select('titles.*')->orderBy('title')->get();
    }
}

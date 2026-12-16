<?php

namespace App\Http\Controllers;

use App\Models\User;

class RankingController extends Controller
{
    public function index()
    {
        $players = User::where('type', 'P')
            ->where('blocked', false)
            ->where('is_guest', false) 
            ->orderByDesc('rank_points')
            ->orderBy('id')
            ->paginate(20, ['id', 'nickname', 'name', 'photo_avatar_filename', 'rank_points']);

        return response()->json($players);
    }
}
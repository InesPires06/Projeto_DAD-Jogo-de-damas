<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\CoinPurchase;
use App\Models\CoinTransaction;
use App\Models\CoinTransactionType;
use App\Models\Game;
use App\Models\Setting;
use App\Models\Tournament;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RealisticDataSeeder extends Seeder
{
    private const ELO_K = 32;

    private array $txTypes = [];
    private array $balances = [];
    private array $ranks = [];
    private array $createdAt = [];

    public function run(): void
    {
        DB::disableQueryLog();
        mt_srand(20261219); // semente fixa para resultados reproduzíveis

        DB::transaction(function () {
            $this->seedSettings();
            $this->loadTransactionTypes();

            $passwordHash = Hash::make('password');

            [$admins, $players, $blockedIds, $deletedIds] = $this->seedUsers($passwordHash);
            $this->seedWalletActivity($players);
            $this->seedStandaloneGames($players);
            $tournaments = $this->seedTournaments($admins[0], $players);
            $this->seedLiveLobbyGames($players);
            $this->seedAuditLogs($admins, $blockedIds, $tournaments);
            $this->syncUsersFinalState(array_merge($players, $blockedIds, $deletedIds));
        });

        $this->command?->info('RealisticDataSeeder concluído com sucesso.');
    }

    private function seedSettings(): void
    {
        $settings = [
            'coins_per_euro' => '10',
            'platform_fee_percent' => '10',
            'ranked_entry_fee' => '5',
            'welcome_bonus' => '50',
            'game_time_limit' => '600',
        ];

        foreach ($settings as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    private function loadTransactionTypes(): void
    {
        $types = CoinTransactionType::all();

        $find = function (array $names, string $dir) use ($types): int {
            foreach ($names as $name) {
                $match = $types->first(fn ($t) => $t->name === $name && $t->type === $dir);
                if ($match) {
                    return (int) $match->id;
                }
            }
            throw new \RuntimeException('Tipo de transação não encontrado: ' . implode('/', $names));
        };

        $this->txTypes = [
            'bonus' => $find(['Bonus'], 'C'),
            'purchase' => $find(['Coin purchase'], 'C'),
            'game_fee' => $find(['Game fee'], 'D'),
            'game_payout' => $find(['Game payout'], 'C'),
            'withdraw' => $find(['Withdraw'], 'D'),
            'tournament_entry' => $find(['Tournament entry', 'Tournament fee'], 'D'),
            'tournament_prize' => $find(['Tournament prize'], 'C'),
        ];
    }

    private function seedUsers(string $passwordHash): array
    {
        $now = now();
        $admins = [];
        $players = [];
        $blockedIds = [];
        $deletedIds = [];

        // Administradores
        $adminSpecs = [
            ['Admin Principal', 'admin@example.com', 'admin'],
            ['Rita Nogueira (Admin)', 'admin2@example.com', 'admin_rita'],
        ];

        foreach ($adminSpecs as $idx => [$name, $email, $nick]) {
            $created = $now->copy()->subDays(180 - $idx * 10);
            $admin = User::create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => $created,
                'password' => $passwordHash,
                'nickname' => $nick,
                'type' => 'A',
                'is_guest' => false,
                'blocked' => false,
                'coins_balance' => 0,
                'rank_points' => 1000,
                'created_at' => $created,
                'updated_at' => $created,
            ]);
            $admins[] = $admin->id;
        }

        // Contas fixas de demonstração (compatíveis com os testes existentes)
        $demoSpecs = [
            ['Test User', 'test@example.com', 'test'],
            ['Second User', 'second@example.com', 'second'],
            ['Player 1', 'player1@example.com', 'player1'],
            ['Player 2', 'player2@example.com', 'player2'],
        ];

        foreach ($demoSpecs as $idx => [$name, $email, $nick]) {
            $created = $now->copy()->subDays(150 - $idx * 5);
            $user = $this->createPlayer($name, $email, $nick, $passwordHash, $created, false);
            $players[] = $user->id;
        }

        // 150 jogadores portugueses realistas
        $firstNames = [
            'João', 'Diogo', 'Tiago', 'Miguel', 'Pedro', 'André', 'Gonçalo', 'Rafael', 'Tomás', 'Martim',
            'Duarte', 'Afonso', 'Francisco', 'Rodrigo', 'Bernardo', 'Henrique', 'Vasco', 'Nuno', 'Rui', 'Bruno',
            'Inês', 'Mariana', 'Beatriz', 'Sofia', 'Ana', 'Carolina', 'Matilde', 'Leonor', 'Catarina', 'Mafalda',
            'Joana', 'Francisca', 'Sara', 'Rita', 'Cláudia', 'Patrícia', 'Helena', 'Marta', 'Filipa', 'Daniela',
        ];
        $lastNames = [
            'Silva', 'Santos', 'Ferreira', 'Pereira', 'Oliveira', 'Costa', 'Rodrigues', 'Martins', 'Jesus', 'Sousa',
            'Fernandes', 'Gonçalves', 'Gomes', 'Lopes', 'Marques', 'Alves', 'Almeida', 'Ribeiro', 'Pinto', 'Carvalho',
            'Teixeira', 'Moreira', 'Correia', 'Mendes', 'Nunes', 'Soares', 'Vieira', 'Monteiro', 'Cardoso', 'Rocha',
        ];

        $usedNicknames = ['admin', 'admin_rita', 'test', 'second', 'player1', 'player2'];

        for ($i = 1; $i <= 150; $i++) {
            $fn = $firstNames[array_rand($firstNames)];
            $ln1 = $lastNames[array_rand($lastNames)];
            $ln2 = $lastNames[array_rand($lastNames)];
            $fullName = $ln1 === $ln2 ? "{$fn} {$ln1}" : "{$fn} {$ln1} {$ln2}";

            $slug = Str::lower(Str::ascii($fn . '.' . $ln1));
            $email = "{$slug}{$i}@damas.pt";

            $baseNick = Str::lower(Str::ascii($fn . substr($ln1, 0, 4)));
            $nick = substr($baseNick, 0, 15) . $i;
            while (in_array($nick, $usedNicknames, true)) {
                $nick = substr($baseNick, 0, 13) . random_int(100, 999);
            }
            $usedNicknames[] = $nick;

            $daysAgo = random_int(3, 175);
            $created = $now->copy()->subDays($daysAgo)->subMinutes(random_int(0, 1400));

            $isBlocked = $i > 147; // últimos 3 bloqueados
            $user = $this->createPlayer($fullName, $email, $nick, $passwordHash, $created, $isBlocked);

            if ($isBlocked) {
                $blockedIds[] = $user->id;
            } else {
                $players[] = $user->id;
            }
        }

        // 2 contas eliminadas (soft delete) para estatísticas/moderação
        for ($d = 1; $d <= 2; $d++) {
            $created = $now->copy()->subDays(120 + $d * 10);
            $user = $this->createPlayer(
                "Conta Encerrada {$d}",
                "deleted_player{$d}@damas.pt",
                "encerrado{$d}",
                $passwordHash,
                $created,
                false
            );
            $user->delete();
            $deletedIds[] = $user->id;
        }

        return [$admins, $players, $blockedIds, $deletedIds];
    }

    private function createPlayer(
        string $name,
        string $email,
        string $nickname,
        string $passwordHash,
        Carbon $createdAt,
        bool $blocked
    ): User {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'email_verified_at' => $createdAt,
            'password' => $passwordHash,
            'nickname' => $nickname,
            'type' => 'P',
            'is_guest' => false,
            'blocked' => $blocked,
            'coins_balance' => 0,
            'rank_points' => 1000,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->balances[$user->id] = 0;
        $this->ranks[$user->id] = 1000;
        $this->createdAt[$user->id] = $createdAt;

        // Bónus de boas-vindas (50 moedas)
        $this->recordTransaction($user->id, $this->txTypes['bonus'], 50, $createdAt);

        return $user;
    }

    private function seedWalletActivity(array $players): void
    {
        // Garantir saldo confortável nas 4 contas de demonstração
        foreach (array_slice($players, 0, 4) as $idx => $userId) {
            $date = $this->createdAt[$userId]->copy()->addDays(2 + $idx);
            $this->recordPurchase($userId, 'deposit', 20, 'MB', $date);
        }

        // Depósitos realistas em ~65% dos restantes jogadores
        foreach (array_slice($players, 4) as $userId) {
            if (random_int(1, 100) > 65) {
                continue;
            }

            $deposits = random_int(1, 3);
            for ($k = 0; $k < $deposits; $k++) {
                [$method, $euros] = $this->randomDepositMethodAndAmount();
                $date = $this->randomDateAfter($this->createdAt[$userId], 10);
                $this->recordPurchase($userId, 'deposit', $euros, $method, $date);
            }
        }

        // Levantamentos (withdraws) em ~25% dos jogadores com saldo suficiente
        foreach ($players as $userId) {
            if (random_int(1, 100) > 25) {
                continue;
            }
            if (($this->balances[$userId] ?? 0) < 150) {
                continue;
            }

            // 100 moedas -> 9€ líquidos (taxa de 10% = 1€), respeita limites do Annex A
            $methods = [
                ['PAYPAL', 9, 100],
                ['MB', 9, 100],
                ['MB', 18, 200],
                ['VISA', 18, 200],
                ['IBAN', 27, 300],
            ];
            $eligible = array_values(array_filter(
                $methods,
                fn ($m) => ($this->balances[$userId] - $m[2]) >= 40
            ));

            if (empty($eligible)) {
                continue;
            }

            [$method, $netEuros, $coinsCost] = $eligible[array_rand($eligible)];
            $date = $this->randomDateAfter($this->createdAt[$userId], 3);
            $this->recordWithdraw($userId, $netEuros, $coinsCost, $method, $date);
        }
    }

    private function seedStandaloneGames(array $players): void
    {
        $endReasonsWin = ['no_pieces', 'blocked', 'resignation', 'timeout'];
        $endReasonsDraw = ['agreement', 'draw_20_moves', 'draw_forcada', 'draw_repetition'];

        // Gerar 420 datas ordenadas cronologicamente para evolução realista do ELO
        $dates = [];
        for ($i = 0; $i < 420; $i++) {
            $dates[] = now()->subDays(random_int(1, 140))->subMinutes(random_int(0, 1400));
        }
        usort($dates, fn (Carbon $a, Carbon $b) => $a->timestamp <=> $b->timestamp);

        foreach ($dates as $beganAt) {
            $eligible = array_values(array_filter(
                $players,
                fn ($id) => $this->createdAt[$id]->lessThan($beganAt)
            ));

            if (count($eligible) < 2) {
                continue;
            }

            $roll = random_int(1, 100);
            $duration = random_int(120, 900);
            $endedAt = $beganAt->copy()->addSeconds($duration);

            // 15% jogos de treino contra Bot
            if ($roll <= 15) {
                $p1 = $eligible[array_rand($eligible)];
                $humanWon = random_int(1, 100) <= 62;
                $reason = $endReasonsWin[array_rand($endReasonsWin)];

                Game::create([
                    'type' => '3',
                    'player1_user_id' => $p1,
                    'player2_user_id' => null,
                    'is_draw' => false,
                    'winner_user_id' => $humanWon ? $p1 : null,
                    'loser_user_id' => $humanWon ? null : $p1,
                    'match_id' => null,
                    'game_type' => 'casual',
                    'stake' => 0,
                    'status' => 'Ended',
                    'is_bot' => true,
                    'began_at' => $beganAt,
                    'last_move_at' => $endedAt,
                    'ended_at' => $endedAt,
                    'total_time' => $duration,
                    'end_reason' => $reason,
                    'board_state' => $this->finishedBoard(false, $humanWon ? 1 : -1),
                    'current_turn' => 1,
                    'time_left_p1' => random_int(80, 520),
                    'time_left_p2' => 600,
                    'moves' => [],
                    'position_hashes' => [],
                    'player1_points' => 0,
                    'player2_points' => 0,
                ]);
                continue;
            }

            // Escolher 2 jogadores distintos (dando alguma preferência às contas demo nos primeiros 4)
            $p1 = (random_int(1, 100) <= 18) ? $players[random_int(0, 3)] : $eligible[array_rand($eligible)];
            $p2 = $eligible[array_rand($eligible)];
            if ($p1 === $p2) {
                continue;
            }

            $isRanked = $roll > 40; // ~60% ranked, ~25% casual multiplayer
            $stake = 5;

            if ($isRanked && ($this->balances[$p1] < $stake || $this->balances[$p2] < $stake)) {
                $isRanked = false;
            }

            $isDraw = random_int(1, 100) <= 12;
            $winnerId = null;
            $loserId = null;

            if ($isDraw) {
                $reason = $endReasonsDraw[array_rand($endReasonsDraw)];
            } else {
                // Jogador com maior ELO tem maior probabilidade de vencer
                $expectedP1 = 1 / (1 + pow(10, ($this->ranks[$p2] - $this->ranks[$p1]) / 400));
                $p1Wins = (mt_rand(1, 1000) / 1000) <= $expectedP1;
                $winnerId = $p1Wins ? $p1 : $p2;
                $loserId = $p1Wins ? $p2 : $p1;
                $reason = $endReasonsWin[array_rand($endReasonsWin)];
            }

            $game = Game::create([
                'type' => '3',
                'player1_user_id' => $p1,
                'player2_user_id' => $p2,
                'is_draw' => $isDraw,
                'winner_user_id' => $winnerId,
                'loser_user_id' => $loserId,
                'match_id' => null,
                'game_type' => $isRanked ? 'ranked' : 'casual',
                'stake' => $isRanked ? $stake : 0,
                'status' => 'Ended',
                'is_bot' => false,
                'began_at' => $beganAt,
                'last_move_at' => $endedAt,
                'ended_at' => $endedAt,
                'total_time' => $duration,
                'end_reason' => $reason,
                'board_state' => $this->finishedBoard($isDraw, $winnerId === $p1 ? 1 : -1),
                'current_turn' => $winnerId === $p1 ? -1 : 1,
                'time_left_p1' => $reason === 'timeout' && $loserId === $p1 ? 0 : random_int(40, 540),
                'time_left_p2' => $reason === 'timeout' && $loserId === $p2 ? 0 : random_int(40, 540),
                'moves' => [],
                'position_hashes' => [],
                'player1_points' => 0,
                'player2_points' => 0,
            ]);

            if ($isRanked) {
                $this->recordTransaction($p1, $this->txTypes['game_fee'], -$stake, $beganAt, $game->id);
                $this->recordTransaction($p2, $this->txTypes['game_fee'], -$stake, $beganAt, $game->id);

                if ($isDraw) {
                    $this->recordTransaction($p1, $this->txTypes['game_payout'], $stake, $endedAt, $game->id);
                    $this->recordTransaction($p2, $this->txTypes['game_payout'], $stake, $endedAt, $game->id);
                } else {
                    $this->recordTransaction($winnerId, $this->txTypes['game_payout'], $stake * 2, $endedAt, $game->id);
                }

                $this->applyElo($p1, $p2, $winnerId, $isDraw);
            }
        }
    }

    private function seedTournaments(int $adminId, array $players): array
    {
        $created = [];

        // 1) 3 Torneios terminados (dois de 4 jogadores e um de 8 jogadores)
        $endedSpecs = [
            ['Taça de Outono Leiria', 10, 8, 55, true],
            ['Torneio Relâmpago ESTG', 5, 4, 28, false],
            ['Copa de Inverno Damas PT', 15, 4, 10, true],
        ];

        foreach ($endedSpecs as [$name, $fee, $maxPlayers, $daysAgo, $forceDrawInFirstMatch]) {
            $startedAt = now()->subDays($daysAgo);
            $pool = $this->pickPlayersWithBalance($players, $maxPlayers, $fee);

            $tournament = Tournament::create([
                'name' => $name,
                'entry_fee' => $fee,
                'prize_pool' => $fee * $maxPlayers,
                'max_players' => $maxPlayers,
                'status' => 'ended',
                'created_by' => $adminId,
                'started_at' => $startedAt,
                'created_at' => $startedAt->copy()->subHours(6),
                'updated_at' => $startedAt,
            ]);

            foreach ($pool as $uid) {
                $tournament->players()->attach($uid);
                if ($fee > 0) {
                    $this->recordTransaction($uid, $this->txTypes['tournament_entry'], -$fee, $startedAt->copy()->subHours(2));
                }
            }

            $totalRounds = (int) log($maxPlayers, 2);
            $currentRoundPlayers = $pool;
            $rounds = [];
            $roundTime = $startedAt->copy();

            for ($roundNum = 1; $roundNum <= $totalRounds; $roundNum++) {
                $matches = [];
                $nextRoundPlayers = [];
                $loserPosition = (1 << max(0, $totalRounds - $roundNum)) + 1;

                for ($i = 0; $i < count($currentRoundPlayers); $i += 2) {
                    $p1 = $currentRoundPlayers[$i];
                    $p2 = $currentRoundPlayers[$i + 1];
                    $slot = intdiv($i, 2);

                    $began = $roundTime->copy()->addMinutes($slot * 3);
                    $duration = random_int(240, 780);
                    $ended = $began->copy()->addSeconds($duration);

                    $isDraw = ($forceDrawInFirstMatch && $roundNum === 1 && $slot === 0);

                    if ($isDraw) {
                        // Regra do torneio: em empate, avançam as peças pretas (player2)
                        $advancingWinnerId = $p2;
                        $loserId = $p1;
                        $gameWinnerId = null;
                        $gameLoserId = null;
                        $reason = 'draw_repetition';
                    } else {
                        $p1Wins = random_int(0, 1) === 1;
                        $advancingWinnerId = $p1Wins ? $p1 : $p2;
                        $loserId = $p1Wins ? $p2 : $p1;
                        $gameWinnerId = $advancingWinnerId;
                        $gameLoserId = $loserId;
                        $reason = ['no_pieces', 'blocked', 'resignation', 'timeout'][random_int(0, 3)];
                    }

                    $game = Game::create([
                        'type' => '3',
                        'player1_user_id' => $p1,
                        'player2_user_id' => $p2,
                        'is_draw' => $isDraw,
                        'winner_user_id' => $gameWinnerId,
                        'loser_user_id' => $gameLoserId,
                        'match_id' => null,
                        'game_type' => 'tournament',
                        'tournament_id' => $tournament->id,
                        'round' => $roundNum,
                        'stake' => 0,
                        'status' => 'Ended',
                        'is_bot' => false,
                        'began_at' => $began,
                        'last_move_at' => $ended,
                        'ended_at' => $ended,
                        'total_time' => $duration,
                        'end_reason' => $reason,
                        'board_state' => $this->finishedBoard($isDraw, $advancingWinnerId === $p1 ? 1 : -1),
                        'current_turn' => 1,
                        'time_left_p1' => random_int(60, 500),
                        'time_left_p2' => random_int(60, 500),
                        'moves' => [],
                        'position_hashes' => [],
                        'player1_points' => 0,
                        'player2_points' => 0,
                    ]);

                    $this->applyElo($p1, $p2, $gameWinnerId, $isDraw);

                    $tournament->players()->updateExistingPivot($loserId, ['position' => $loserPosition]);
                    $nextRoundPlayers[] = $advancingWinnerId;

                    $matches[] = [
                        'slot' => $slot,
                        'player1_id' => $p1,
                        'player2_id' => $p2,
                        'game_ids' => [(int) $game->id],
                        'current_game_id' => (int) $game->id,
                        'winner_id' => (int) $advancingWinnerId,
                        'status' => 'ended',
                        'decided_by_tiebreak' => $isDraw,
                    ];
                }

                $rounds[] = [
                    'number' => $roundNum,
                    'matches' => $matches,
                ];

                $currentRoundPlayers = $nextRoundPlayers;
                $roundTime = $roundTime->copy()->addMinutes(25);
            }

            $championId = (int) $currentRoundPlayers[0];
            $tournament->players()->updateExistingPivot($championId, ['position' => 1]);
            $tournament->update([
                'winner_id' => $championId,
                'ended_at' => $roundTime,
                'bracket' => [
                    'total_rounds' => $totalRounds,
                    'rounds' => $rounds,
                ],
            ]);

            if ($tournament->prize_pool > 0) {
                $this->recordTransaction($championId, $this->txTypes['tournament_prize'], (int) $tournament->prize_pool, $roundTime);
            }

            $created[] = $tournament;
        }

        // 2) 1 Torneio EM CURSO (Final a decorrer: test@example.com vs player1@example.com)
        $liveFee = 10;
        $livePlayers = [$players[0], $players[1], $players[2], $players[3]];
        $liveStart = now()->subHours(2);

        $liveTournament = Tournament::create([
            'name' => 'Torneio de Natal em Direto',
            'entry_fee' => $liveFee,
            'prize_pool' => $liveFee * 4,
            'max_players' => 4,
            'status' => 'in_progress',
            'created_by' => $adminId,
            'started_at' => $liveStart,
        ]);

        foreach ($livePlayers as $uid) {
            $liveTournament->players()->attach($uid);
            $this->recordTransaction($uid, $this->txTypes['tournament_entry'], -$liveFee, $liveStart->copy()->subMinutes(15));
        }

        $semi1 = Game::create([
            'type' => '3',
            'player1_user_id' => $players[0],
            'player2_user_id' => $players[1],
            'is_draw' => false,
            'winner_user_id' => $players[0],
            'loser_user_id' => $players[1],
            'game_type' => 'tournament',
            'tournament_id' => $liveTournament->id,
            'round' => 1,
            'status' => 'Ended',
            'is_bot' => false,
            'began_at' => $liveStart,
            'last_move_at' => $liveStart->copy()->addMinutes(8),
            'ended_at' => $liveStart->copy()->addMinutes(8),
            'total_time' => 480,
            'end_reason' => 'no_pieces',
            'board_state' => $this->finishedBoard(false, 1),
            'current_turn' => -1,
            'time_left_p1' => 410,
            'time_left_p2' => 355,
            'moves' => [],
            'position_hashes' => [],
            'stake' => 0,
        ]);
        $this->applyElo($players[0], $players[1], $players[0], false);
        $liveTournament->players()->updateExistingPivot($players[1], ['position' => 3]);

        $semi2 = Game::create([
            'type' => '3',
            'player1_user_id' => $players[2],
            'player2_user_id' => $players[3],
            'is_draw' => false,
            'winner_user_id' => $players[2],
            'loser_user_id' => $players[3],
            'game_type' => 'tournament',
            'tournament_id' => $liveTournament->id,
            'round' => 1,
            'status' => 'Ended',
            'is_bot' => false,
            'began_at' => $liveStart,
            'last_move_at' => $liveStart->copy()->addMinutes(11),
            'ended_at' => $liveStart->copy()->addMinutes(11),
            'total_time' => 660,
            'end_reason' => 'blocked',
            'board_state' => $this->finishedBoard(false, 1),
            'current_turn' => -1,
            'time_left_p1' => 390,
            'time_left_p2' => 280,
            'moves' => [],
            'position_hashes' => [],
            'stake' => 0,
        ]);
        $this->applyElo($players[2], $players[3], $players[2], false);
        $liveTournament->players()->updateExistingPivot($players[3], ['position' => 3]);

        $initialBoard = $this->initialBoard();
        $finalGame = Game::create([
            'type' => '3',
            'player1_user_id' => $players[0],
            'player2_user_id' => $players[2],
            'is_draw' => false,
            'game_type' => 'tournament',
            'tournament_id' => $liveTournament->id,
            'round' => 2,
            'status' => 'Playing',
            'is_bot' => false,
            'began_at' => now()->subMinutes(5),
            'last_move_at' => null, // relógio arranca no 1.º movimento
            'board_state' => $initialBoard,
            'current_turn' => 1,
            'time_left_p1' => 600,
            'time_left_p2' => 600,
            'moves' => [],
            'position_hashes' => [md5(json_encode($initialBoard) . '|1')],
            'total_time' => 0,
            'player1_points' => 0,
            'player2_points' => 0,
            'stake' => 0,
        ]);

        $liveTournament->update([
            'bracket' => [
                'total_rounds' => 2,
                'rounds' => [
                    [
                        'number' => 1,
                        'matches' => [
                            [
                                'slot' => 0,
                                'player1_id' => $players[0],
                                'player2_id' => $players[1],
                                'game_ids' => [(int) $semi1->id],
                                'current_game_id' => (int) $semi1->id,
                                'winner_id' => $players[0],
                                'status' => 'ended',
                                'decided_by_tiebreak' => false,
                            ],
                            [
                                'slot' => 1,
                                'player1_id' => $players[2],
                                'player2_id' => $players[3],
                                'game_ids' => [(int) $semi2->id],
                                'current_game_id' => (int) $semi2->id,
                                'winner_id' => $players[2],
                                'status' => 'ended',
                                'decided_by_tiebreak' => false,
                            ],
                        ],
                    ],
                    [
                        'number' => 2,
                        'matches' => [
                            [
                                'slot' => 0,
                                'player1_id' => $players[0],
                                'player2_id' => $players[2],
                                'game_ids' => [(int) $finalGame->id],
                                'current_game_id' => (int) $finalGame->id,
                                'winner_id' => null,
                                'status' => 'playing',
                                'decided_by_tiebreak' => false,
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $created[] = $liveTournament;

        // 3) 2 Torneios ABERTOS prontos para inscrições na demo
        $openSpecs = [
            ['Desafio Aberto 4 Jogadores', 5, 4, 2],
            ['Grande Torneio de Ano Novo', 10, 8, 5],
        ];

        foreach ($openSpecs as [$name, $fee, $maxPlayers, $enrolledCount]) {
            $enrolled = $this->pickPlayersWithBalance(array_slice($players, 4), $enrolledCount, $fee);

            $openT = Tournament::create([
                'name' => $name,
                'entry_fee' => $fee,
                'prize_pool' => $fee * count($enrolled),
                'max_players' => $maxPlayers,
                'status' => 'open',
                'created_by' => $adminId,
            ]);

            foreach ($enrolled as $uid) {
                $openT->players()->attach($uid);
                $this->recordTransaction($uid, $this->txTypes['tournament_entry'], -$fee, now()->subHours(random_int(1, 24)));
            }

            $created[] = $openT;
        }

        // 4) 1 Torneio CANCELADO (oculto no lobby, visível na BD/auditoria com reembolsos)
        $cancelledEnrolled = $this->pickPlayersWithBalance(array_slice($players, 4), 2, 10);
        $cancelledT = Tournament::create([
            'name' => 'Torneio Experimental (Cancelado)',
            'entry_fee' => 10,
            'prize_pool' => 0,
            'max_players' => 8,
            'status' => 'cancelled',
            'created_by' => $adminId,
            'ended_at' => now()->subDays(14),
            'created_at' => now()->subDays(16),
        ]);

        foreach ($cancelledEnrolled as $uid) {
            $cancelledT->players()->attach($uid);
            $this->recordTransaction($uid, $this->txTypes['tournament_entry'], -10, now()->subDays(15));
            $this->recordTransaction($uid, $this->txTypes['tournament_prize'], 10, now()->subDays(14));
        }

        $created[] = $cancelledT;

        return $created;
    }

    private function seedLiveLobbyGames(array $players): void
    {
        $board = $this->initialBoard();
        $hash = [md5(json_encode($board) . '|1')];

        // 2 jogos ativos públicos (para testar modo Espectador no lobby)
        $livePairs = [
            [$players[5], $players[6], 'ranked', 5],
            [$players[7], $players[8], 'casual', 0],
        ];

        foreach ($livePairs as [$p1, $p2, $type, $stake]) {
            if ($type === 'ranked' && ($this->balances[$p1] < $stake || $this->balances[$p2] < $stake)) {
                $type = 'casual';
                $stake = 0;
            }

            $game = Game::create([
                'type' => '3',
                'player1_user_id' => $p1,
                'player2_user_id' => $p2,
                'is_draw' => false,
                'game_type' => $type,
                'stake' => $stake,
                'status' => 'Playing',
                'is_bot' => false,
                'began_at' => now()->subMinutes(3),
                'last_move_at' => null,
                'board_state' => $board,
                'current_turn' => 1,
                'time_left_p1' => 600,
                'time_left_p2' => 600,
                'moves' => [],
                'position_hashes' => $hash,
                'total_time' => 0,
                'player1_points' => 0,
                'player2_points' => 0,
            ]);

            if ($type === 'ranked') {
                $this->recordTransaction($p1, $this->txTypes['game_fee'], -$stake, now()->subMinutes(3), $game->id);
                $this->recordTransaction($p2, $this->txTypes['game_fee'], -$stake, now()->subMinutes(3), $game->id);
            }
        }

        // 2 jogos abertos à espera de oponente no lobby (1 casual, 1 ranked)
        $pendingSpecs = [
            [$players[9], 'casual', 0],
            [$players[10], 'ranked', 5],
        ];

        foreach ($pendingSpecs as [$p1, $type, $stake]) {
            if ($type === 'ranked' && $this->balances[$p1] < $stake) {
                $type = 'casual';
                $stake = 0;
            }

            $game = Game::create([
                'type' => '3',
                'player1_user_id' => $p1,
                'player2_user_id' => null,
                'is_draw' => false,
                'game_type' => $type,
                'stake' => $stake,
                'status' => 'Pending',
                'is_bot' => false,
                'began_at' => now()->subMinutes(2),
                'last_move_at' => null,
                'board_state' => $board,
                'current_turn' => 1,
                'time_left_p1' => 600,
                'time_left_p2' => 600,
                'moves' => [],
                'position_hashes' => $hash,
                'total_time' => 0,
                'player1_points' => 0,
                'player2_points' => 0,
            ]);

            if ($type === 'ranked') {
                $this->recordTransaction($p1, $this->txTypes['game_fee'], -$stake, now()->subMinutes(2), $game->id);
            }
        }
    }

    private function seedAuditLogs(array $admins, array $blockedIds, array $tournaments): void
    {
        $adminId = $admins[0];

        foreach ($blockedIds as $idx => $uid) {
            AuditLog::create([
                'admin_id' => $admins[$idx % count($admins)],
                'action' => 'user_blocked',
                'target_type' => 'User',
                'target_id' => $uid,
                'details' => ['reason' => 'Comportamento abusivo / manipulação de partidas'],
                'created_at' => now()->subDays(20 - $idx * 4),
                'updated_at' => now()->subDays(20 - $idx * 4),
            ]);
        }

        foreach ($tournaments as $idx => $tournament) {
            AuditLog::create([
                'admin_id' => $adminId,
                'action' => $tournament->status === 'cancelled' ? 'tournament_cancelled' : 'tournament_created',
                'target_type' => 'Tournament',
                'target_id' => $tournament->id,
                'details' => [
                    'name' => $tournament->name,
                    'entry_fee' => $tournament->entry_fee,
                    'max_players' => $tournament->max_players,
                ],
                'created_at' => $tournament->created_at ?? now()->subDays(5 + $idx),
                'updated_at' => $tournament->created_at ?? now()->subDays(5 + $idx),
            ]);
        }

        AuditLog::create([
            'admin_id' => $adminId,
            'action' => 'setting_updated',
            'target_type' => 'Setting',
            'target_id' => 1,
            'details' => ['key' => 'ranked_entry_fee', 'old' => '3', 'new' => '5'],
            'created_at' => now()->subDays(45),
            'updated_at' => now()->subDays(45),
        ]);
    }

    private function syncUsersFinalState(array $userIds): void
    {
        foreach (array_unique($userIds) as $uid) {
            DB::table('users')->where('id', $uid)->update([
                'coins_balance' => (int) ($this->balances[$uid] ?? 0),
                'rank_points' => (int) ($this->ranks[$uid] ?? 1000),
            ]);
        }
    }

    private function recordTransaction(
        int $userId,
        int $typeId,
        int $coins,
        Carbon $datetime,
        ?int $gameId = null,
        ?array $custom = null
    ): CoinTransaction {
        $this->balances[$userId] = ($this->balances[$userId] ?? 0) + $coins;

        return CoinTransaction::create([
            'user_id' => $userId,
            'game_id' => $gameId,
            'coin_transaction_type_id' => $typeId,
            'coins' => $coins,
            'transaction_datetime' => $datetime,
            'custom' => $custom,
        ]);
    }

    private function recordPurchase(
        int $userId,
        string $type,
        int $euros,
        string $paymentType,
        Carbon $datetime
    ): void {
        // 10 moedas por euro menos 10% taxa da plataforma = 9 moedas líquidas por euro
        $netCoins = $euros * 9;
        $feeEuros = round($euros * 0.10, 2);

        $tx = $this->recordTransaction(
            $userId,
            $this->txTypes['purchase'],
            $netCoins,
            $datetime,
            null,
            ['gross_euros' => $euros, 'fee_euros' => $feeEuros, 'fee_percent' => 10]
        );

        CoinPurchase::create([
            'purchase_datetime' => $datetime,
            'user_id' => $userId,
            'type' => $type,
            'coin_transaction_id' => $tx->id,
            'euros' => $euros,
            'payment_type' => $paymentType,
            'payment_reference' => $this->validPaymentReference($paymentType, $userId),
            'custom' => ['platform_fee_euros' => $feeEuros],
        ]);
    }

    private function recordWithdraw(
        int $userId,
        int $netEuros,
        int $coinsCost,
        string $paymentType,
        Carbon $datetime
    ): void {
        $grossEuros = round($coinsCost / 10, 2);
        $feeEuros = round($grossEuros - $netEuros, 2);

        $tx = $this->recordTransaction(
            $userId,
            $this->txTypes['withdraw'],
            -$coinsCost,
            $datetime,
            null,
            ['gross_euros' => $grossEuros, 'net_euros' => $netEuros, 'fee_euros' => $feeEuros, 'fee_percent' => 10]
        );

        CoinPurchase::create([
            'purchase_datetime' => $datetime,
            'user_id' => $userId,
            'type' => 'withdraw',
            'coin_transaction_id' => $tx->id,
            'euros' => $netEuros,
            'payment_type' => $paymentType,
            'payment_reference' => $this->validPaymentReference($paymentType, $userId),
            'custom' => ['platform_fee_euros' => $feeEuros],
        ]);
    }

    private function randomDepositMethodAndAmount(): array
    {
        // Respeita limites máximos por método definidos no Annex A
        $options = [
            ['MBWAY', [2, 3, 5]],
            ['PAYPAL', [5, 8, 10]],
            ['MB', [5, 10, 15, 20]],
            ['VISA', [10, 15, 20, 30]],
            ['IBAN', [15, 25, 40, 50]],
        ];

        [$method, $amounts] = $options[array_rand($options)];

        return [$method, $amounts[array_rand($amounts)]];
    }

    private function validPaymentReference(string $method, int $userId): string
    {
        return match ($method) {
            'MBWAY' => ['91', '92', '93', '96'][random_int(0, 3)] . str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT),
            'PAYPAL' => "user{$userId}@mail.pt", // <= 30 chars, não começa por 'xx'
            'IBAN' => 'PT50' . str_pad((string) random_int(1000000000, 9999999999), 11, '0', STR_PAD_LEFT) . str_pad((string) random_int(1000000000, 9999999999), 10, '0', STR_PAD_LEFT),
            'MB' => random_int(10000, 89999) . '-' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'VISA' => '4' . random_int(1, 9) . str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT) . str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT),
            default => '912345678',
        };
    }

    private function applyElo(int $p1, int $p2, ?int $winnerId, bool $isDraw): void
    {
        $r1 = $this->ranks[$p1] ?? 1000;
        $r2 = $this->ranks[$p2] ?? 1000;

        $s1 = $isDraw ? 0.5 : ($winnerId === $p1 ? 1.0 : 0.0);
        $e1 = 1 / (1 + pow(10, ($r2 - $r1) / 400));

        $this->ranks[$p1] = max(0, (int) round($r1 + self::ELO_K * ($s1 - $e1)));
        $this->ranks[$p2] = max(0, (int) round($r2 + self::ELO_K * ((1 - $s1) - (1 - $e1))));
    }

    private function pickPlayersWithBalance(array $pool, int $count, int $minBalance): array
    {
        $eligible = array_values(array_filter(
            $pool,
            fn ($uid) => ($this->balances[$uid] ?? 0) >= $minBalance
        ));
        shuffle($eligible);

        return array_slice($eligible, 0, $count);
    }

    private function randomDateAfter(Carbon $from, int $minDaysBeforeNow = 1): Carbon
    {
        $startTs = $from->timestamp + 3600;
        $endTs = max($startTs + 3600, now()->subDays($minDaysBeforeNow)->timestamp);

        return Carbon::createFromTimestamp(random_int($startTs, $endTs));
    }

    private function initialBoard(): array
    {
        return [
            [0, -1, 0, -1, 0, -1, 0, -1],
            [-1, 0, -1, 0, -1, 0, -1, 0],
            [0, -1, 0, -1, 0, -1, 0, -1],
            [0, 0, 0, 0, 0, 0, 0, 0],
            [0, 0, 0, 0, 0, 0, 0, 0],
            [1, 0, 1, 0, 1, 0, 1, 0],
            [0, 1, 0, 1, 0, 1, 0, 1],
            [1, 0, 1, 0, 1, 0, 1, 0],
        ];
    }

    private function finishedBoard(bool $isDraw, int $winnerSide): array
    {
        $board = array_fill(0, 8, array_fill(0, 8, 0));

        if ($isDraw) {
            $board[0][7] = 2;
            $board[7][0] = -2;
            return $board;
        }

        if ($winnerSide === 1) {
            $board[1][4] = 2;
            $board[3][2] = 1;
        } else {
            $board[6][3] = -2;
            $board[4][5] = -1;
        }

        return $board;
    }
}
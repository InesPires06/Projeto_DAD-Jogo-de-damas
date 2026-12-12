<?php

namespace App\Services\Checkers;

class GameEngine
{
    public function validateMove(array $board, array $move, int $player): ?array
    {
        $legalMoves = $this->getAllLegalMoves($board, $player);

        foreach ($legalMoves as $legal) {
            if ($legal['to_row'] == $move['to_row'] && $legal['to_col'] == $move['to_col'] &&
                $legal['from_row'] == $move['from_row'] && $legal['from_col'] == $move['from_col']) {
                return $this->executeMove($board, $legal);
            }
        }
        return null;
    }

    public function getAllLegalMoves(array $board, int $player): array
    {
        $allCaptures = $this->findAllCaptures($board, $player);
        if (count($allCaptures) > 0) {
            return $this->filterBestCaptures($allCaptures);
        }
        return $this->findNormalMoves($board, $player);
    }

    private function findNormalMoves(array $board, int $player): array
    {
        $moves = [];
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $piece = $board[$r][$c];
                if (($player === 1 && $piece > 0) || ($player === -1 && $piece < 0)) {
                    $directions = abs($piece) === 1 
                        ? ($player === 1 ? [[-1, -1], [-1, 1]] : [[1, -1], [1, 1]])
                        : [[-1, -1], [-1, 1], [1, -1], [1, 1]];

                    foreach ($directions as [$dr, $dc]) {
                        if (abs($piece) === 1) {
                            $nr = $r + $dr; $nc = $c + $dc;
                            if ($this->isInside($nr, $nc) && $board[$nr][$nc] === 0) {
                                $moves[] = ['from_row' => $r, 'from_col' => $c, 'to_row' => $nr, 'to_col' => $nc, 'captures' => []];
                            }
                        } else {
                            $nr = $r + $dr; $nc = $c + $dc;
                            while ($this->isInside($nr, $nc) && $board[$nr][$nc] === 0) {
                                $moves[] = ['from_row' => $r, 'from_col' => $c, 'to_row' => $nr, 'to_col' => $nc, 'captures' => []];
                                $nr += $dr; $nc += $dc;
                            }
                        }
                    }
                }
            }
        }
        return $moves;
    }

    private function findAllCaptures(array $board, int $player): array
    {
        $allCaptures = [];
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $piece = $board[$r][$c];
                if (($player === 1 && $piece > 0) || ($player === -1 && $piece < 0)) {
                    $this->exploreCaptures($board, $r, $c, $r, $c, $player, $piece, [], $allCaptures, []);
                }
            }
        }
        return $allCaptures;
    }

    private function exploreCaptures($board, $startR, $startC, $currentR, $currentC, $player, $piece, $capturedSoFar, &$allCaptures, $visited)
    {
        $foundMore = false;
        $directions = abs($piece) === 1
            ? ($player === 1 ? [[-1, -1], [-1, 1]] : [[1, -1], [1, 1]])
            : [[-1, -1], [-1, 1], [1, -1], [1, 1]];

        foreach ($directions as [$dr, $dc]) {
            if (abs($piece) === 1) {
                $midR = $currentR + $dr; $midC = $currentC + $dc;
                $destR = $currentR + 2 * $dr; $destC = $currentC + 2 * $dc;

                if ($this->isInside($destR, $destC) && $board[$destR][$destC] === 0 && !in_array("$midR,$midC", $visited)) {
                    $midPiece = $board[$midR][$midC];
                    if (($player === 1 && $midPiece < 0) || ($player === -1 && $midPiece > 0)) {
                        $foundMore = true;
                        $newVisited = array_merge($visited, ["$midR,$midC"]);
                        // Guardar as coordenadas exatas da peça capturada
                        $newCaptured = array_merge($capturedSoFar, [['row' => $midR, 'col' => $midC, 'piece' => $midPiece, 'landing_row' => $destR, 'landing_col' => $destC]]);
                        $this->exploreCaptures($board, $startR, $startC, $destR, $destC, $player, $piece, $newCaptured, $allCaptures, $newVisited);
                    }
                }
            } else {
                $midR = $currentR + $dr; $midC = $currentC + $dc;
                $enemyFound = false; $enemyPiece = 0; $enemyR = 0; $enemyC = 0;

                while ($this->isInside($midR, $midC)) {
                    if ($board[$midR][$midC] !== 0) {
                        if ($enemyFound) break; 
                        if (($player === 1 && $board[$midR][$midC] < 0) || ($player === -1 && $board[$midR][$midC] > 0)) {
                            if (!in_array("$midR,$midC", $visited)) {
                                $enemyFound = true;
                                $enemyPiece = $board[$midR][$midC];
                                $enemyR = $midR; $enemyC = $midC; // Guardar coordenadas do inimigo
                            } else { break; }
                        } else { break; }
                    } else if ($enemyFound) {
                        $foundMore = true;
                        $newVisited = array_merge($visited, ["$enemyR,$enemyC"]);
                        // AQUI: Guardar as coordenadas exatas da peça capturada pela Dama
                        $newCaptured = array_merge($capturedSoFar, [['row' => $enemyR, 'col' => $enemyC, 'piece' => $enemyPiece, 'landing_row' => $midR, 'landing_col' => $midC]]);
                        $this->exploreCaptures($board, $startR, $startC, $midR, $midC, $player, $piece, $newCaptured, $allCaptures, $newVisited);
                    }
                    $midR += $dr; $midC += $dc;
                }
            }
        }

        if (!$foundMore && count($capturedSoFar) > 0) {
            $allCaptures[] = [
                'from_row' => $startR, 'from_col' => $startC, 
                'to_row' => $currentR, 'to_col' => $currentC,
                'captures' => $capturedSoFar
            ];
        }
    }

    private function filterBestCaptures(array $captures): array
    {
        $maxQuantity = 0;
        $maxQuality = 0;

        foreach ($captures as $cap) {
            $quantity = count($cap['captures']);
            // CORREÇÃO: Aceder a $p['piece'] em vez de $p
            $quality = count(array_filter($cap['captures'], function($p) { return abs($p['piece']) === 2; }));
            
            if ($quantity > $maxQuantity) {
                $maxQuantity = $quantity;
                $maxQuality = $quality;
            } elseif ($quantity === $maxQuantity) {
                if ($quality > $maxQuality) $maxQuality = $quality;
            }
        }

        return array_values(array_filter($captures, function($cap) use ($maxQuantity, $maxQuality) {
            $quantity = count($cap['captures']);
            // CORREÇÃO: Aceder a $p['piece'] em vez de $p
            $quality = count(array_filter($cap['captures'], function($p) { return abs($p['piece']) === 2; }));
            return $quantity === $maxQuantity && $quality === $maxQuality;
        }));
    }

    private function executeMove(array $board, array $move): array
    {
        $fromR = $move['from_row']; $fromC = $move['from_col'];
        $toR = $move['to_row']; $toC = $move['to_col'];
        $piece = $board[$fromR][$fromC];

        // CORREÇÃO: Remover as peças usando as coordenadas exatas!
        foreach ($move['captures'] as $cap) {
            $board[$cap['row']][$cap['col']] = 0;
        }

        $board[$toR][$toC] = $this->checkPromotion($piece, $toR);
        $board[$fromR][$fromC] = 0;

        return $board;
    }

    private function isInside($r, $c) { return $r >= 0 && $r < 8 && $c >= 0 && $c < 8; }

    private function checkPromotion(int $piece, int $toRow): int
    {
        if ($piece === 1 && $toRow === 0) return 2;  
        if ($piece === -1 && $toRow === 7) return -2; 
        return $piece;
    }
}
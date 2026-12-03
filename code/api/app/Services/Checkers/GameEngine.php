<?php

namespace App\Services\Checkers;

class GameEngine
{
    // Peão Branco = 1, Dama Branca = 2
    // Peão Preto = -1, Dama Preta = -2

    /**
     * Valida e aplica um movimento.
     */
    public function validateMove(array $board, array $move, int $player): ?array
    {
        $fromRow = $move['from_row'];
        $fromCol = $move['from_col'];
        $toRow = $move['to_row'];
        $toCol = $move['to_col'];

        $piece = $board[$fromRow][$fromCol];
        
        // 1. Verificar se a peça é do jogador correto
        if ($player === 1 && $piece <= 0) return null; 
        if ($player === -1 && $piece >= 0) return null; 

        // 2. Verificar se o destino está vazio
        if ($board[$toRow][$toCol] !== 0) return null;

        // 3. Verificar se há capturas obrigatórias no tabuleiro
        $hasMandatoryCapture = $this->hasAnyCaptureAvailable($board, $player);

        // 4. Calcular diferença
        $rowDiff = abs($toRow - $fromRow);
        $colDiff = abs($toCol - $fromCol);

        if ($rowDiff !== $colDiff) return null; // Não é diagonal

        // --- LÓGICA PARA PEÃO (1 ou -1) ---
        if (abs($piece) === 1) {
            // Movimento simples (1 casa)
            if ($rowDiff === 1) {
                if ($hasMandatoryCapture) return null; // Bloqueado se houver capturas
                
                // Verificar direção (peão só anda para a frente)
                if ($player === 1 && $toRow > $fromRow) return null; // Branco só sobe
                if ($player === -1 && $toRow < $fromRow) return null; // Preto só desce

                $board[$toRow][$toCol] = $this->checkPromotion($piece, $toRow);
                $board[$fromRow][$fromCol] = 0;
                return $board;
            }

            // Captura (2 casas)
            if ($rowDiff === 2) {
                $midRow = ($fromRow + $toRow) / 2;
                $midCol = ($fromCol + $toCol) / 2;
                $midPiece = $board[$midRow][$midCol];

                if ($player === 1 && $midPiece >= 0) return null;
                if ($player === -1 && $midPiece <= 0) return null;

                $board[$toRow][$toCol] = $this->checkPromotion($piece, $toRow);
                $board[$fromRow][$fromCol] = 0;
                $board[$midRow][$midCol] = 0; 
                return $board;
            }
        }

        // --- LÓGICA PARA DAMA (2 ou -2) ---
        if (abs($piece) === 2) {
            $directionRow = ($toRow - $fromRow) > 0 ? 1 : -1;
            $directionCol = ($toCol - $fromCol) > 0 ? 1 : -1;

            // Movimento simples (Dama desliza)
            if ($rowDiff > 1) {
                if ($hasMandatoryCapture) return null; // Bloqueado se houver capturas

                // Verificar se o caminho está livre
                for ($i = 1; $i < $rowDiff; $i++) {
                    if ($board[$fromRow + ($i * $directionRow)][$fromCol + ($i * $directionCol)] !== 0) {
                        return null; // Caminho bloqueado
                    }
                }

                $board[$toRow][$toCol] = $piece;
                $board[$fromRow][$fromCol] = 0;
                return $board;
            }
            
            // Nota: A captura da Dama à distância será implementada no próximo passo.
        }

        return null;
    }

    /**
     * Transforma um peão em Dama se chegar ao fim do tabuleiro.
     */
    private function checkPromotion(int $piece, int $toRow): int
    {
        if ($piece === 1 && $toRow === 0) return 2;  // Peão Branco vira Dama Branca
        if ($piece === -1 && $toRow === 7) return -2; // Peão Preto vira Dama Preta
        return $piece;
    }

    /**
     * Verifica se o jogador tem alguma captura possível no tabuleiro.
     */
    private function hasAnyCaptureAvailable(array $board, int $player): bool
    {
        for ($row = 0; $row < 8; $row++) {
            for ($col = 0; $col < 8; $col++) {
                $piece = $board[$row][$col];
                if (($player === 1 && $piece > 0) || ($player === -1 && $piece < 0)) {
                    $directions = [[-2, -2], [-2, 2], [2, -2], [2, 2]];
                    foreach ($directions as [$dRow, $dCol]) {
                        $toRow = $row + $dRow;
                        $toCol = $col + $dCol;
                        $midRow = $row + ($dRow / 2);
                        $midCol = $col + ($dCol / 2);

                        if ($toRow >= 0 && $toRow < 8 && $toCol >= 0 && $toCol < 8) {
                            $midPiece = $board[$midRow][$midCol];
                            $destPiece = $board[$toRow][$toCol];

                            if ($destPiece === 0) {
                                if ($player === 1 && $midPiece < 0) return true;
                                if ($player === -1 && $midPiece > 0) return true;
                            }
                        }
                    }
                }
            }
        }
        return false;
    }
}
<?php
declare(strict_types=1);

namespace App\Poker;

/** A real 52-card deck. Card id 0..51: rank = id % 13 + 2, suit = intdiv(id, 13) (s,h,d,c). */
final class Deck
{
    /** @var int[] cards still in the deck; the top of the deck is the END of the array */
    private array $cards;
    /** @var int[] */
    private array $dealt = [];
    /** @var int[] */
    private array $burned = [];

    public function __construct()
    {
        $this->cards = range(0, 51);
    }

    /** Unbiased Fisher-Yates using a CSPRNG. */
    public function shuffle(): void
    {
        $this->cards = range(0, 51);
        $this->dealt = [];
        $this->burned = [];
        for ($i = 51; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$this->cards[$i], $this->cards[$j]] = [$this->cards[$j], $this->cards[$i]];
        }
    }

    public function deal(): int
    {
        if ($this->cards === []) {
            throw new \RuntimeException('Deck is empty');
        }
        $c = array_pop($this->cards);
        $this->dealt[] = $c;
        return $c;
    }

    public function burn(): void
    {
        if ($this->cards === []) {
            throw new \RuntimeException('Deck is empty');
        }
        $this->burned[] = array_pop($this->cards);
    }

    /** Next $n cards from the top without removing them (used only for post-hand "what if" review). @return int[] */
    public function peek(int $n): array
    {
        return array_slice(array_reverse($this->cards), 0, $n);
    }

    public function count(): int
    {
        return count($this->cards);
    }

    /** @return int[] */
    public function dealtCards(): array
    {
        return $this->dealt;
    }

    /** @return int[] */
    public function burnedCards(): array
    {
        return $this->burned;
    }
}

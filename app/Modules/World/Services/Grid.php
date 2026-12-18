<?php

namespace App\Modules\World\Services;

/** A mutable collision grid used while building a WorldMap. */
final class Grid
{
    /** @var list<list<bool>> true = blocked */
    private array $blocked;

    public function __construct(public readonly int $width, public readonly int $height, bool $blocked = true)
    {
        $this->blocked = array_fill(0, $height, array_fill(0, $width, $blocked));
    }

    public function set(int $x, int $y, bool $blocked): void
    {
        if ($this->inside($x, $y)) {
            $this->blocked[$y][$x] = $blocked;
        }
    }

    public function fill(int $x, int $y, int $width, int $height, bool $blocked): void
    {
        for ($row = $y; $row < $y + $height; $row++) {
            for ($column = $x; $column < $x + $width; $column++) {
                $this->set($column, $row, $blocked);
            }
        }
    }

    public function blocked(int $x, int $y): bool
    {
        return ! $this->inside($x, $y) || $this->blocked[$y][$x];
    }

    public function inside(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->width && $y < $this->height;
    }

    /** @return list<string> */
    public function rows(): array
    {
        return array_map(fn (array $row) => implode('', array_map(fn (bool $blocked) => $blocked ? '#' : '.', $row)), $this->blocked);
    }

    /**
     * The free tile closest to ($x, $y) (breadth-first), skipping tiles for which $skip returns true.
     *
     * @param  callable(int, int): bool  $skip
     * @return array{x: int, y: int}|null
     */
    public function nearestFree(int $x, int $y, callable $skip): ?array
    {
        $x = max(0, min($this->width - 1, $x));
        $y = max(0, min($this->height - 1, $y));
        $queue = [[$x, $y]];
        $seen = ["$x:$y" => true];

        for ($i = 0; $i < count($queue); $i++) {
            [$cx, $cy] = $queue[$i];
            if (! $this->blocked($cx, $cy) && ! $skip($cx, $cy)) {
                return ['x' => $cx, 'y' => $cy];
            }
            foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                $nx = $cx + $dx;
                $ny = $cy + $dy;
                if ($this->inside($nx, $ny) && ! isset($seen["$nx:$ny"])) {
                    $seen["$nx:$ny"] = true;
                    $queue[] = [$nx, $ny];
                }
            }
        }

        return null;
    }
}

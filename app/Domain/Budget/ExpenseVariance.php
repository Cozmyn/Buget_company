<?php
namespace App\Domain\Budget;
use InvalidArgumentException;
final readonly class ExpenseVariance
{
    public function __construct(public int $planned, public int $actual)
    {
        if ($planned<0 || $actual<0) throw new InvalidArgumentException('Sumele nu pot fi negative.');
    }
    public function difference(): int { return $this->actual-$this->planned; }
    public function remaining(): int { return $this->planned-$this->actual; }
    public function utilization(): ?float {
        return $this->planned===0?null:round($this->actual/$this->planned*100,2);
    }
    public function status(): string {
        if ($this->actual>$this->planned) return 'overrun';
        if ($this->planned===0) return 'no_budget';
        // ceil(0.8 * planned), using only integers and no overflow.
        $threshold=intdiv($this->planned,5)*4+intdiv(($this->planned%5)*4+4,5);
        return $this->actual>=$threshold?'warning':'within';
    }
}

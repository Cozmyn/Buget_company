<?php
namespace App\Support;
use DateTimeImmutable;
use InvalidArgumentException;
final readonly class Period
{
    public function __construct(public int $year, public ?int $month=null)
    {
        if ($year<2000 || $year>2100 || ($month!==null && ($month<1 || $month>12))) {
            throw new InvalidArgumentException('Perioada selectată nu este validă.');
        }
    }
    public function start(): DateTimeImmutable {
        return new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00',$this->year,$this->month??1));
    }
    public function endExclusive(): DateTimeImmutable {
        return $this->start()->modify($this->month===null?'+1 year':'+1 month');
    }
    public function months(): array { return $this->month===null?range(1,12):[$this->month]; }
}

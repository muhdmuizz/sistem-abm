<?php

namespace App\Services;

use DateTimeImmutable;

/** Inclusive, start-date-based calendar duration with month-end clamping. */
final class TempohKalendar
{
    public static function parts(?string $start, ?string $end): ?array
    {
        if(!$start||!$end)return null;
        $a=DateTimeImmutable::createFromFormat('!Y-m-d',$start);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$end);
        if(!$a||!$b||$a->format('Y-m-d')!==$start||$b->format('Y-m-d')!==$end||$b<$a)return null;
        $limit=$b->modify('+1 day');
        $shift=static function(DateTimeImmutable $date,int $months): DateTimeImmutable {
            $first=$date->modify('first day of this month')->modify('+'.$months.' months');
            return $first->setDate((int)$first->format('Y'),(int)$first->format('n'),min((int)$date->format('j'),(int)$first->format('t')));
        };
        $years=(int)$limit->format('Y')-(int)$a->format('Y');
        if($shift($a,$years*12)>$limit)$years--;
        $anchor=$shift($a,$years*12);$months=((int)$limit->format('Y')-(int)$anchor->format('Y'))*12+(int)$limit->format('n')-(int)$anchor->format('n');
        if($shift($anchor,$months)>$limit)$months--;
        $days=$shift($anchor,$months)->diff($limit)->days;
        return compact('years', 'months', 'days');
    }
}

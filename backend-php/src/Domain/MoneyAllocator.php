<?php declare(strict_types=1);
namespace FairShare\Domain;

final class MoneyAllocator
{
    /** @param array<string,int> $weights @return array<string,int> */
    public static function byWeight(int $amountMinor, array $weights): array
    {
        if ($amountMinor <= 0 || $weights === []) throw new \InvalidArgumentException('Positive amount and targets required.');
        ksort($weights, SORT_STRING);
        $total = array_sum($weights);
        if ($total <= 0 || min($weights) <= 0) throw new \InvalidArgumentException('Weights must be positive integers.');
        $result=[];$assigned=0;$remainders=[];
        foreach($weights as $id=>$weight){$raw=$amountMinor*$weight;$base=intdiv($raw,$total);$result[$id]=$base;$assigned+=$base;$remainders[$id]=$raw%$total;}
        uasort($remainders,fn(int $a,int $b)=>$b<=>$a);
        foreach(array_keys($remainders) as $id){if($assigned===$amountMinor)break;$result[$id]++;$assigned++;}
        ksort($result,SORT_STRING);
        return $result;
    }

    /** @param list<string> $ids @return array<string,int> */
    public static function equal(int $amountMinor,array $ids):array{return self::byWeight($amountMinor,array_fill_keys(array_values(array_unique($ids)),1));}

    /** @param array<string,int> $amounts @return array<string,int> */
    public static function exact(int $amountMinor,array $amounts):array
    {
        if($amountMinor<=0||$amounts===[]||min($amounts)<0||array_sum($amounts)!==$amountMinor)throw new \InvalidArgumentException('Exact shares must sum to the transaction amount.');
        ksort($amounts,SORT_STRING);return $amounts;
    }
}

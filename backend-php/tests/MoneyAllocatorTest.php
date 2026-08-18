<?php declare(strict_types=1);
require dirname(__DIR__).'/src/Domain/MoneyAllocator.php';
use FairShare\Domain\MoneyAllocator;

function same(array $expected,array $actual,string $message):void{if($expected!==$actual){fwrite(STDERR,$message.' expected='.json_encode($expected).' actual='.json_encode($actual).PHP_EOL);exit(1);}}
same(['A'=>334,'B'=>333,'C'=>333],MoneyAllocator::equal(1000,['C','B','A']),'Rest cents are deterministic.');
same(['A'=>250,'B'=>750],MoneyAllocator::byWeight(1000,['A'=>1,'B'=>3]),'Weights are proportional.');
same(['A'=>1,'B'=>1],MoneyAllocator::exact(2,['B'=>1,'A'=>1]),'Exact allocation is normalized.');
echo "MoneyAllocator tests passed.\n";

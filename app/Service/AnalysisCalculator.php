<?php

declare(strict_types=1);

namespace App\Service;

interface AnalysisCalculator
{
    /**
     * @param array<int,array{id:int,code:string,start_date:string,end_date:string,data:array<string,string>}> $exercises
     * @param array<int,array{id:int,code:string}> $analyses
     * @return array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>}>}>
     */
    public function calculate(array $exercises, array $analyses): array;
}

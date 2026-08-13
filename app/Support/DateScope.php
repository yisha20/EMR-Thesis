<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

class DateScope
{
    public static function range(Request $request)
    {
        $scope=$request->input('date_scope','today'); $today=Carbon::today();
        if ($scope==='all') return [null,null,$scope];
        if ($scope==='yesterday') return [$today->copy()->subDay(),$today->copy()->subDay(),$scope];
        if ($scope==='last7') return [$today->copy()->subDays(6),$today,$scope];
        if ($scope==='month') return [$today->copy()->startOfMonth(),$today->copy()->endOfMonth(),$scope];
        if ($scope==='custom') {
            $from=$request->filled('from')?Carbon::parse($request->from)->startOfDay():$today;
            $to=$request->filled('to')?Carbon::parse($request->to)->endOfDay():$from->copy()->endOfDay();
            return [$from,$to,$scope];
        }
        return [$today,$today,'today'];
    }

    public static function apply($query, Request $request, $column, array $activeStatuses=[])
    {
        [$from,$to]=self::range($request);
        if (! $from) return $query;
        return $query->where(function($q) use($column,$from,$to,$activeStatuses){
            $q->whereBetween($column,[$from->copy()->startOfDay(),$to->copy()->endOfDay()]);
            if ($activeStatuses) $q->orWhereIn('status',$activeStatuses);
        });
    }
}

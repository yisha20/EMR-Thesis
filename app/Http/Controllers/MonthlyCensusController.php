<?php
namespace App\Http\Controllers;
use App\Services\MonthlyCensusService; use Illuminate\Http\Request; use Illuminate\Pagination\LengthAwarePaginator; use Barryvdh\DomPDF\Facade\Pdf;
class MonthlyCensusController extends Controller {
 public function index(Request $r,MonthlyCensusService $s){$month=$this->month($r);$report=$s->generate($month);$per=in_array((int)$r->per_page,[15,25,50],true)?(int)$r->per_page:25;$p=LengthAwarePaginator::resolveCurrentPage();$records=new LengthAwarePaginator($report['rows']->forPage($p,$per),$report['rows']->count(),$per,$p,['path'=>$r->url(),'query'=>$r->query()]);return view('reports.monthly-census',compact('report','records','month'));}
 public function print(Request $r,MonthlyCensusService $s){$month=$this->month($r);$report=$s->generate($month);return view('reports.monthly-census-print',compact('report','month'));}
 public function pdf(Request $r,MonthlyCensusService $s){$month=$this->month($r);$report=$s->generate($month);return Pdf::loadView('reports.monthly-census-print',compact('report','month'))->setPaper('a4','landscape')->download('monthly-clinic-census-'.$month.'.pdf');}
 private function month(Request $r){return preg_match('/^\d{4}-\d{2}$/',(string)$r->month)?$r->month:now()->format('Y-m');}
}

<?php
namespace App\Http\Controllers;
use App\FluxConnect\Marketplace;
use Illuminate\Http\Request;
final class MarketplaceController extends Controller {
    public function index(Request $request,Marketplace $marketplace){
        abort_unless($request->user()->role==='owner',403);
        $data=$request->validate(['q'=>['nullable','string','max:100'],'category'=>['nullable','string','max:50'],'status'=>['nullable','in:ready,restricted,planned']]);
        $catalog=collect($marketplace->catalog((int)$request->user()->organization_id));
        $categories=$catalog->pluck('category')->unique()->sort()->values();
        $q=trim($data['q']??'');$category=$data['category']??'';$status=$data['status']??'';
        $entries=$catalog->filter(fn($a)=>($category===''||$a['category']===$category)&&($status===''||$a['status']===$status)&&($q===''||str_contains(mb_strtolower($a['name'].' '.$a['description'].' '.$a['category']),mb_strtolower($q))))->values();
        return view('portal.marketplace',compact('entries','categories','q','category','status'));
    }
}

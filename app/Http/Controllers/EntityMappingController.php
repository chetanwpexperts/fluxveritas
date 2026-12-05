<?php
namespace App\Http\Controllers;
use App\Portal\EntityMapping;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
final class EntityMappingController extends Controller {
    public function index(Request $request,EntityMapping $mapping){
        $entities=$mapping->scope($request->user())->orderByDesc('id')->simplePaginate(25);
        return view('portal.entities',['entities'=>$entities,'types'=>EntityMapping::TYPES]);
    }
    public function create(Request $request,EntityMapping $mapping){
        $mapping->scope($request->user());
        $data=$request->validate(['name'=>['required','string','max:150'],'type'=>['required',Rule::in(EntityMapping::TYPES)]]);
        return redirect()->route('entities.show',$mapping->create($request->user(),$data));
    }
    public function show(Request $request,int $id,EntityMapping $mapping){
        $entity=$mapping->scope($request->user())->where('id',$id)->first();
        abort_unless($entity,404);
        $data=$request->validate(['record_type'=>['nullable',Rule::in(EntityMapping::RECORD_TYPES)],'record_id'=>['nullable','integer','min:1']]);
        $type=$data['record_type']??'project';
        return view('portal.entity',['entity'=>$entity,'links'=>$mapping->links($request->user(),$id),
            'types'=>EntityMapping::RECORD_TYPES,'relationships'=>EntityMapping::RELATIONSHIPS,'type'=>$type,
            'recordId'=>$data['record_id']??null,'candidates'=>$mapping->candidates($request->user(),$type,isset($data['record_id'])?(int)$data['record_id']:null)]);
    }
    public function link(Request $request,int $id,EntityMapping $mapping){
        $mapping->scope($request->user());
        $data=$request->validate(['record_type'=>['required',Rule::in(EntityMapping::RECORD_TYPES)],'record_id'=>['required','integer','min:1'],
            'relationship'=>['required',Rule::in(EntityMapping::RELATIONSHIPS)],'confirm'=>['accepted']]);
        $mapping->link($request->user(),$id,$data);
        return redirect()->route('entities.show',$id)->with('status','Relationship recorded.');
    }
    public function unlink(Request $request,int $id,int $linkId,EntityMapping $mapping){
        $mapping->unlink($request->user(),$id,$linkId);
        return redirect()->route('entities.show',$id)->with('status','Relationship removed. Source records unchanged.');
    }
}

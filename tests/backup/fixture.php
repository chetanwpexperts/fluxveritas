<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
$driver=config('database.default');
$c=config('database.connections.'.$driver);
if(!app()->environment('testing')||!in_array($driver,['mysql','pgsql'],true)||$c['host']!=='127.0.0.1'||!in_array($c['database'],['fluxveritas_backup_source','fluxveritas_backup_restore'],true)){throw new RuntimeException('Disposable backup fixture only');}
if(($argv[1]??'')==='seed'&&$c['database']==='fluxveritas_backup_source'){
    foreach(['a','b'] as $slug){
        $org=Organization::create(['name'=>'Backup '.$slug,'slug'=>'backup-'.$slug]);
        $u=new User(['name'=>'Owner','email'=>$slug.'@example.com','password'=>'synthetic-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();
        $tool=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'example/'.$slug,'credential'=>'synthetic-token-'.$slug]);
        IntegrationEvent::create(['tool_connection_id'=>$tool->id,'external_id'=>'event-'.$slug,'kind'=>'commit','occurred_at'=>now(),'metadata'=>['repository'=>'example/'.$slug]]);
    }
    echo "Synthetic fixture seeded.\n";exit;
}
if(($argv[1]??'')!=='verify'||$c['database']!=='fluxveritas_backup_restore'){throw new RuntimeException('Invalid fixture operation');}
if(Organization::count()!==2||User::count()!==2||ToolConnection::count()!==2||IntegrationEvent::count()!==2){throw new RuntimeException('Restored row counts differ');}
foreach(['a','b'] as $slug){
    $org=Organization::where('slug','backup-'.$slug)->sole();
    $u=User::where('organization_id',$org->id)->sole();
    $tool=ToolConnection::where('organization_id',$org->id)->sole();
    $event=IntegrationEvent::where('tool_connection_id',$tool->id)->sole();
    if($u->email!==$slug.'@example.com'||!Hash::check('synthetic-password-123',$u->password)||$tool->credential!=='synthetic-token-'.$slug||$tool->getRawOriginal('credential')===$tool->credential||$event->external_id!=='event-'.$slug||$event->metadata!==['repository'=>'example/'.$slug]){throw new RuntimeException('Restored relationships, hashes or ciphertext differ');}
}
if(DB::table('migrations')->count()<1){throw new RuntimeException('Missing migration history');}
echo "Restored rows, tenant relationships, password hashes, encrypted credentials and migration history verified.\n";

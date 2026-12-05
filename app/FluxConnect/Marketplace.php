<?php
namespace App\FluxConnect;
use Illuminate\Support\Facades\DB;
final class Marketplace {
    public function catalog(int $org): array {
        $poll=DB::table('tool_connections')->where('organization_id',$org)->selectRaw('driver, count(*) as total')->groupBy('driver')->pluck('total','driver');
        $entries=[
            ['github','GitHub','Development','GH','Import recent commit events from a repository.','ready','tools.index',['driver'=>'github'],'repository-setup','Repository owner/name and scoped Contents read token.'],
            ['gitlab','GitLab','Development','GL','Import recent commit events from GitLab.com.','ready','tools.index',['driver'=>'gitlab'],'repository-setup','Numeric project ID and scoped read_api token.'],
            ['rest','REST API','Universal','API','Import normalized events from an approved HTTPS JSON endpoint.',empty(config('fluxconnect.rest_hosts'))?'restricted':'ready','tools.index',[],'rest-setup','Operator-approved hostname, token and event field mapping.'],
            ['webhook','Webhooks','Universal','WH','Receive signed events from compatible applications or adapters.','ready','webhooks.index',[],'','Configure sender to sign payloads using HMAC-SHA256.'],
            ['mcp','MCP','AI tools','MCP','Discover tools on an approved remote server. Execution is separately controlled.',empty(config('fluxmcp.hosts'))?'restricted':'ready','mcp.index',[],'','Approved HTTPS endpoint and bearer credential.'],
            ['slack','Slack','Communication','SL','Channel notifications and events are planned.','planned',null,[],'',''],
            ['teams','Microsoft Teams','Communication','MT','Team messages and notifications are planned.','planned',null,[],'',''],
            ['jira','Jira','Project management','JI','Issue and project events are planned.','planned',null,[],'',''],
            ['trello','Trello','Project management','TR','Board and card events are planned.','planned',null,[],'',''],
            ['sheets','Google Sheets','Productivity','GS','Spreadsheet data integration is planned.','planned',null,[],'',''],
            ['wordpress','WordPress','Websites','WP','Website events are planned.','planned',null,[],'',''],
            ['woocommerce','WooCommerce','Commerce','WC','Order events are planned.','planned',null,[],'',''],
            ['stripe','Stripe','Commerce','ST','Payment events are planned.','planned',null,[],'',''],
            ['mysql','MySQL','Databases','MY','Direct database integration is planned.','planned',null,[],'',''],
            ['pgsql','PostgreSQL','Databases','PG','Direct database integration is planned.','planned',null,[],'',''],
        ];
        $counts=['github'=>(int)($poll['github']??0),'gitlab'=>(int)($poll['gitlab']??0),'rest'=>(int)($poll['rest']??0),
            'webhook'=>DB::table('webhook_sources')->where('organization_id',$org)->count(),
            'mcp'=>DB::table('mcp_connections')->where('organization_id',$org)->count()];
        return array_map(function($row)use($counts){
            [$id,$name,$category,$mark,$description,$status,$route,$params,$anchor,$requirements]=$row;
            return compact('id','name','category','mark','description','status','route','params','anchor','requirements')+['count'=>$counts[$id]??0];
        },$entries);
    }
}

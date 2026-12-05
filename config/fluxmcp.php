<?php
return ['execution_enabled'=>(bool)env('FLUXMCP_EXECUTION_ENABLED',false),'hosts'=>array_values(array_filter(array_map('trim',explode(',',(string)env('FLUXMCP_HOSTS','')))))];

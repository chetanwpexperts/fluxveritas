<?php
return ['hosts'=>array_values(array_filter(array_map('trim',explode(',',(string)env('FLUXMCP_HOSTS','')))))];

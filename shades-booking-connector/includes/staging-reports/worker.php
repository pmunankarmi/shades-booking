<?php
// Local macOS CLI transport. Fixed staging host and narrow read-only allowlist.
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
$i=json_decode(stream_get_contents(STDIN,65537),true); $path=$i['path']??''; $method=$i['method']??'';
$prefix='Employee-Dashboard/Requests/';
$get=['Invoices/GetInvoices.php','Management/GetConfig.php','Management/GetClosedDates.php'];
$valid=$method==='GET' && (in_array($path,array_map(fn($p)=>$prefix.$p,$get),true) || preg_match('~^Employee-Dashboard/Requests/(?:Invoices/GetInvoiceItems\.php\?Invoice|Memberships/GetMembership\.php\?Membership|Reservations/GetReservationDetails\.php\?Reservation)=[1-9][0-9]*$~D',$path));
$valid=$valid || ($method==='POST' && in_array($path,['Authentication/Requests/RequestLogin.php',$prefix.'Dashboard/FilterReservations.php',$prefix.'Memberships/GetActiveMembers.php',$prefix.'Memberships/GetPendingMembers.php'],true));
if(!$valid) { echo json_encode(['error'=>'Unsupported staging request']); exit; }
$c=curl_init('https://service.shades.orionstaging.dev/api/'.$path); $body=''; $cookies=[]; $headers=[];
foreach($i['cookies']??[] as $name=>$value) { if(preg_match('/^[a-zA-Z0-9_-]+$/D',$name) && is_string($value) && !preg_match('/[\r\n;]/',$value)) $headers[]=$name.'='.$value; }
$options=[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CAINFO=>$i['ca'],CURLOPT_COOKIE=>implode('; ',$headers),CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_USERAGENT=>'ShadesStagingReports/0.1',
CURLOPT_HEADERFUNCTION=>function($c,$line)use(&$cookies){if(preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i',$line,$m))$cookies[]=['name'=>$m[1],'value'=>$m[2]];return strlen($line);},
CURLOPT_WRITEFUNCTION=>function($c,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>2097152)return 0;$body.=$chunk;return strlen($chunk);}];
if($method==='POST') { $options[CURLOPT_POST]=true; $options[CURLOPT_POSTFIELDS]=http_build_query($i['body']??[]); }
curl_setopt_array($c,$options); $ok=curl_exec($c); $status=curl_getinfo($c,CURLINFO_HTTP_CODE); curl_close($c);
echo json_encode($ok===false?['error'=>'Staging connection failed']:['status'=>$status,'body'=>$body,'cookies'=>$cookies]);

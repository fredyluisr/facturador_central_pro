<?php
declare(strict_types=1);

require_once __DIR__.'/../model/sesion_central.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');

if(!sesionCentralActiva()){
    http_response_code(401);
    echo json_encode(['ok'=>false,'mensaje'=>'La sesión ha vencido.']);
    exit;
}

$ruc=preg_replace('/\D/','',(string)($_GET['ruc']??''));
if(!preg_match('/^\d{11}$/',$ruc)){
    http_response_code(422);
    echo json_encode(['ok'=>false,'mensaje'=>'Ingresa un RUC válido de 11 dígitos.']);
    exit;
}

try{
    $url='https://apiconsultadatos.intelsoftperu.com/api/v1/ruc/'.rawurlencode($ruc);
    $curl=curl_init($url);
    curl_setopt_array($curl,[
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>10,
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>['Accept: application/json'],
    ]);

    $envFile=dirname(__DIR__).'/.env';
    $env=is_file($envFile)?parse_ini_file($envFile,false,INI_SCANNER_RAW):[];
    $caBundle=trim((string)($env['CONSULTAS_CA_BUNDLE']??''));
    if($caBundle!==''){
        if(!is_file($caBundle)||!is_readable($caBundle))throw new RuntimeException('El certificado configurado para consultas no está disponible.');
        curl_setopt($curl,CURLOPT_CAINFO,$caBundle);
    }

    $body=curl_exec($curl);
    $curlError=curl_error($curl);
    $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    curl_close($curl);
    if($body===false||$curlError!=='')throw new RuntimeException('No se pudo conectar con el servicio de consulta RUC.');
    if($status<200||$status>=300)throw new RuntimeException('El servicio de consulta RUC respondió con HTTP '.$status.'.');

    $json=json_decode((string)$body,true);
    if(!is_array($json))throw new RuntimeException('La consulta devolvió una respuesta JSON inválida.');

    // Formato vigente usado por iFact: [{"id":"RUC", "razon_social":"..."}].
    $payload=$json;
    if(isset($json['data'])&&is_array($json['data']))$payload=$json['data'];
    elseif(isset($json['resultado'])&&is_array($json['resultado']))$payload=$json['resultado'];
    if(array_is_list($payload))$payload=is_array($payload[0]??null)?$payload[0]:[];

    $pick=static function(array $source,array $keys):string{
        foreach($keys as $key){$value=$source[$key]??null;if(is_scalar($value)&&trim((string)$value)!=='')return trim((string)$value);}
        return '';
    };

    $success=$payload['success']??true;
    if($success===false||$success===0||$success==='0')throw new RuntimeException($pick($payload,['message','mensaje','error'])?:'No se encontraron datos para este RUC.');

    $result=[
        'ruc'=>$pick($payload,['ruc','id','numero_documento','numeroDocumento'])?:$ruc,
        'razon_social'=>$pick($payload,['razon_social','razonSocial','nombre_o_razon_social','nombre']),
        'nombre_comercial'=>$pick($payload,['nombre_comercial','nombreComercial']),
        'direccion'=>$pick($payload,['direccion','direccion_completa','direccionCompleta']),
        'ubigeo'=>$pick($payload,['ubigeo','codigo_ubigeo','codigoUbigeo']),
        'departamento'=>$pick($payload,['departamento']),
        'provincia'=>$pick($payload,['provincia']),
        'distrito'=>$pick($payload,['distrito']),
        'estado'=>$pick($payload,['estado']),
        'condicion'=>$pick($payload,['condicion']),
    ];
    if($result['razon_social']==='')throw new RuntimeException($pick($payload,['message','mensaje','error'])?:'No se encontraron datos para este RUC.');

    echo json_encode(['ok'=>true,'empresa'=>$result],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $exception){
    error_log('Consulta RUC central: '.$exception->getMessage());
    http_response_code(502);
    echo json_encode(['ok'=>false,'mensaje'=>'No fue posible consultar el RUC en este momento.'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}

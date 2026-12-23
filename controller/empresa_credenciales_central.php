<?php
declare(strict_types=1);
require_once __DIR__.'/../model/sesion_central.php';
require_once __DIR__.'/../model/panel_central.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
if(!sesionCentralActiva()){http_response_code(401);echo json_encode(['ok'=>false,'mensaje'=>'Sesión no válida.']);exit;}
try{
 $id=max(0,(int)($_GET['id']??0));
 if($id<1)throw new InvalidArgumentException('Empresa no válida.');
 echo json_encode(['ok'=>true,'credenciales'=>PanelCentral::credencialesEmpresa($id)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $exception){http_response_code(400);echo json_encode(['ok'=>false,'mensaje'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}

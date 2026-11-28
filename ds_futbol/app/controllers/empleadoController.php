<?php

	namespace app\controllers;
	use app\models\mainModel;
	use DateTime;

	class empleadoController extends mainModel{

		/*----------  Módulo empleado  ----------*/
		public function registrarEmpleadoControlador(){
			# Almacenando datos#
			$empleado_sedeid 			= $this->limpiarCadena($_POST['empleado_sedeid']);
			$empleado_tipoidentificacion= $this->limpiarCadena($_POST['empleado_tipoidentificacion']);
			$empleado_identificacion	= $this->limpiarCadena($_POST['empleado_identificacion']);
			$empleado_nombre			= $this->limpiarCadena($_POST['empleado_nombre']);
			$empleado_correo			= $this->limpiarCadena($_POST['empleado_correo']);		    		    
			$empleado_celular			= $this->limpiarCadena($_POST['empleado_celular']);
			$empleado_direccion			= $this->limpiarCadena($_POST['empleado_direccion']);
			$empleado_tipopersonalid 	= $this->limpiarCadena($_POST['empleado_tipopersonalid']);
			$empleado_especialidadid	= $this->limpiarCadena($_POST['empleado_especialidadid'] ?? '');
			$empleado_fechaingreso		= $this->limpiarCadena($_POST['empleado_fechaingreso']);
			$empleado_genero 			= $this->limpiarCadena($_POST['empleado_genero']);
			$empleado_sueldo			= $this->limpiarCadena($_POST['empleado_sueldo']);			
			$empleado_estado			= "A";

			$empleado_sueldo = str_replace(['$', ',', ' '], '', $empleado_sueldo);

			# Verificando campos obligatorios #
			if($empleado_identificacion=="" || $empleado_nombre=="" || $empleado_celular=="" || $empleado_correo==""){
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);
			}

			# Verificando campos obligatorios #
			if($empleado_tipopersonalid == "TPP"){
				$empleado_especialidadid = $this->limpiarCadena($_POST['empleado_especialidadid'] ?? '');
			}else{				
				$empleado_especialidadid = "";
			}

			# Verificando email #
			if($empleado_correo!=""){
				if(filter_var($empleado_correo, FILTER_VALIDATE_EMAIL)){
					$check_email=$this->ejecutarConsulta("SELECT empleado_correo FROM sujeto_empleado WHERE empleado_correo = :correo", [':correo' => $empleado_correo]);
					if($check_email->rowCount()>0){
						$alerta=[
							"tipo"=>"simple",
							"titulo"=>"Error",
							"texto"=>"El EMAIL ya se encuentra registrado en el sistema, por favor verifique e intente nuevamente",
							"icono"=>"error"
						];
						return json_encode($alerta);
					}
				}else{
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Error",
						"texto"=>"Ha ingresado un correo electrónico no válido",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}
			}

				# Verificando celular #
				if($empleado_celular!=""){
				$check_movil=$this->ejecutarConsulta("SELECT empleado_celular FROM sujeto_empleado WHERE empleado_celular = :celular", [':celular' => $empleado_celular]);
				if($check_movil->rowCount()>0){
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Error",
						"texto"=>"Número de celular ya existe",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}
			}

			# Directorio de imagenes #
			$img_dir="../views/imagenes/fotos/empleado/";
			$codigo=rand(0,100);

			# Comprobar si se selecciono una imagen #
			if($_FILES['empleado_foto']['name']!="" && $_FILES['empleado_foto']['size']>0){

				# Creando directorio #
				if(!file_exists($img_dir)){
					if(!mkdir($img_dir,0777)){
						$alerta=[
							"tipo"=>"simple",
							"titulo"=>"Error",
							"texto"=>"Error al crear el directorio",
							"icono"=>"error"
						];
						return json_encode($alerta);
					} 
				}

				# Verificando formato de imagenes #
				if(mime_content_type($_FILES['empleado_foto']['tmp_name'])!="image/jpeg" && mime_content_type($_FILES['empleado_foto']['tmp_name'])!="image/png"){
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Error",
						"texto"=>"Imagen tiene un formato no permitido",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}

				# Verificando peso de imagen #
				if(($_FILES['empleado_foto']['size']/1024)>4000){
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Error",
						"texto"=>"Imagen seleccionada supera el peso permitido 4MB",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}

				# Nombre de la foto #
				$foto=str_ireplace(" ","_",$empleado_identificacion);
				$foto=$foto."_".$codigo;

				# Extension de la imagen #
				switch(mime_content_type($_FILES['empleado_foto']['tmp_name'])){
					case 'image/jpeg':
						$foto=$foto.".jpg";
					break;
					case 'image/png':
						$foto=$foto.".png";
					break;
				}

				$maxWidth = 800;
				$maxHeight = 600;

				chmod($img_dir,0777);
				$inputFile = ($_FILES['empleado_foto']['tmp_name']);
					$outputFile = $img_dir.$foto;

				# Moviendo imagen al directorio #
				//if(!move_uploaded_file($_FILES['alumno_foto']['tmp_name'],$img_dir.$foto)){
				if ($this->resizeImageGD($inputFile, $maxWidth, $maxHeight, $outputFile)) {
					
				}else{
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Ocurrió un error",
						"texto"=>"No es posible subir la imagen al sistema en este momento",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}

			}else{
				$foto="";
			}
			$empleado_datos_reg=[
				[
					"campo_nombre"=>"empleado_sedeid",
					"campo_marcador"=>":Sede",
					"campo_valor"=>$empleado_sedeid
				],
				[
					"campo_nombre"=>"empleado_tipoidentificacion",
					"campo_marcador"=>":TipoIdentificacion",
					"campo_valor"=>$empleado_tipoidentificacion
				],
				[
					"campo_nombre"=>"empleado_identificacion",
					"campo_marcador"=>":Identificacion",
					"campo_valor"=>$empleado_identificacion
				],
				[
					"campo_nombre"=>"empleado_nombre",
					"campo_marcador"=>":Nombre",
					"campo_valor"=>$empleado_nombre
				],				
				[
					"campo_nombre"=>"empleado_correo",
					"campo_marcador"=>":Correo",
					"campo_valor"=>$empleado_correo
				],				
				[
					"campo_nombre"=>"empleado_celular",
					"campo_marcador"=>":Celular",
					"campo_valor"=>$empleado_celular
				],
				[
					"campo_nombre"=>"empleado_direccion",
					"campo_marcador"=>":Direccion",
					"campo_valor"=>$empleado_direccion
				],
				[
					"campo_nombre"=>"empleado_tipopersonalid",
					"campo_marcador"=>":TipoPersonal",
					"campo_valor"=>$empleado_tipopersonalid
				],	
				[
					"campo_nombre"=>"empleado_especialidadid",
					"campo_marcador"=>":Especialidad",
					"campo_valor"=>$empleado_especialidadid
				],			
				[
					"campo_nombre"=>"empleado_fechaingreso",
					"campo_marcador"=>":Fechaingreso",
					"campo_valor"=>$empleado_fechaingreso
				],
				[
					"campo_nombre"=>"empleado_genero",
					"campo_marcador"=>":Genero",
					"campo_valor"=>$empleado_genero
				],
				[
					"campo_nombre"=>"empleado_sueldo",
					"campo_marcador"=>":Sueldo",
					"campo_valor"=>$empleado_sueldo
				],
				[
					"campo_nombre"=>"empleado_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>$empleado_estado
				],
				[
					"campo_nombre"=>"empleado_foto",
					"campo_marcador"=>":Foto",
					"campo_valor"=>$foto
				]
			];

			$registrar_empleado=$this->guardarDatos("sujeto_empleado",$empleado_datos_reg);

			if($registrar_empleado->rowCount()==1){
				$alerta=[
					"tipo"=>"redireccionar",
					"url"=>APP_URL.'empleadoList/',
					"titulo"=>"Empleado registrado",
					"texto"=>"El empleado ".$empleado_nombre." se registró correctamente",
					"icono"=>"success"
				];
			}else{
				
				if(is_file($img_dir.$foto)){
					chmod($img_dir.$foto,0777);
					unlink($img_dir.$foto);
				}

				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No se pudo registrar el empleado, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
        }

        public function listarOptionSede($sedeid){
			$option="";

			/* Las activas y la que ya tiene el empleado, aunque esté inactiva. */
			$consulta_datos="SELECT sede_id, sede_nombre FROM general_sede WHERE " . sql_sede_activa('sede_id', (int)$sedeid);	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				if($sedeid == $rows['sede_id']){	
					$option.='<option value='.$rows['sede_id'].' selected="selected">'.$rows['sede_nombre'].'</option>';
				}else{
					$option.='<option value='.$rows['sede_id'].'>'.$rows['sede_nombre'].'</option>';
				}					
			}
			return $option;
		}

		/** Sedes para el filtro: sólo las activas (2026-11-27). */
		public function sedesFiltroEmpleado(): array{
			$lista = [];
			foreach ($this->ejecutarConsulta("SELECT sede_id, sede_nombre FROM general_sede
					WHERE " . sql_sede_activa('sede_id', 0) . "
					ORDER BY sede_nombre")->fetchAll() as $f) {
				$lista[(int)$f['sede_id']] = $f['sede_nombre'];
			}
			return $lista;
		}

		/** Tipos de personal para el filtro: ['TPP' => 'Profesor', …]. */
		public function tiposFiltroEmpleado(): array{
			$lista = [];
			foreach ($this->ejecutarConsulta("SELECT C.catalogo_valor, C.catalogo_descripcion
					FROM general_tabla_catalogo C INNER JOIN general_tabla T ON T.tabla_id = C.catalogo_tablaid
					WHERE T.tabla_nombre = 'tipo_personal' AND C.catalogo_estado = 'A'
					ORDER BY C.catalogo_descripcion")->fetchAll() as $f) {
				$lista[$f['catalogo_valor']] = $f['catalogo_descripcion'];
			}
			return $lista;
		}

		/*----------  Empleados ingresados (vista empleadoList)  ----------*/
		/*
		| Una fila por empleado: quién es (foto, cédula, tipo y especialidad),
		| sede, contacto, acceso al sistema y estado. Marcado de fichas
		| (.ds-crud): tabla en escritorio y ficha por debajo de 992 px.
		|
		| ANTES: ocho columnas con float-end, sin el estado a la vista (sólo el
		| texto del botón Activar/Inactivar lo delataba) y los datos sin
		| escapar. El botón «Registrar» de honorarios abría otra pestaña.
		*/
		/*
		| CRITERIOS DE BÚSQUEDA (2026-11-25)
		|
		|   sede     0 = todas
		|   tipo     tipo de personal ('' = todos)
		|   estado   'A' activos, 'I' inactivos, '' los dos
		|   acceso   'con' usuario activo, 'sin' sin usuario, 'inactivo' usuario inactivo
		|   q        nombre, identificación, correo o celular
		|
		| $resumen recibe las cifras de lo filtrado: total, activos,
		| inactivos y sin usuario.
		|
		| El botón Editar ya no lleva a /empleadoList/{id}/: abre el modal con
		| los datos de la fila (data-empleado). Esos datos sólo salen para
		| quien puede editar.
		*/
		public function listarEmpleados(array $f = [], ?array &$resumen = null){
			$sql = "SELECT E.empleado_id, E.empleado_identificacion, E.empleado_nombre, E.empleado_correo,
						E.empleado_celular, E.empleado_foto, E.empleado_estado, S.sede_nombre,
						E.empleado_sedeid, E.empleado_tipoidentificacion, E.empleado_direccion, E.empleado_tipopersonalid,
						E.empleado_especialidadid, E.empleado_fechaingreso, E.empleado_genero, E.empleado_sueldo,
						TP.catalogo_descripcion AS tipo, ES.catalogo_descripcion AS especialidad,
						U.usuario_estado
					FROM sujeto_empleado E
					LEFT JOIN general_sede S ON S.sede_id = E.empleado_sedeid
					LEFT JOIN seguridad_usuario U ON U.usuario_empleadoid = E.empleado_id
					LEFT JOIN general_tabla_catalogo TP ON TP.catalogo_valor = E.empleado_tipopersonalid
					       AND TP.catalogo_tablaid = (SELECT tabla_id FROM general_tabla WHERE tabla_nombre = 'tipo_personal' LIMIT 1)
					LEFT JOIN general_tabla_catalogo ES ON ES.catalogo_valor = E.empleado_especialidadid
					       AND ES.catalogo_tablaid = (SELECT tabla_id FROM general_tabla WHERE tabla_nombre = 'especialidad_empleado' LIMIT 1)
					WHERE E.empleado_estado IN ('A','I')";
			$p = [];
			if ((int)($f['sede'] ?? 0) > 0) { $sql .= " AND E.empleado_sedeid = :sede"; $p[':sede'] = (int)$f['sede']; }
			if ((string)($f['tipo'] ?? '') !== '') { $sql .= " AND E.empleado_tipopersonalid = :tipo"; $p[':tipo'] = (string)$f['tipo']; }
			if (in_array($f['estado'] ?? '', ['A', 'I'], true)) { $sql .= " AND E.empleado_estado = :estado"; $p[':estado'] = $f['estado']; }
			switch ($f['acceso'] ?? '') {
				case 'con':      $sql .= " AND U.usuario_estado = 'A'"; break;
				case 'inactivo': $sql .= " AND U.usuario_estado = 'I'"; break;
				case 'sin':      $sql .= " AND U.usuario_estado IS NULL"; break;
			}
			$q = trim((string)($f['q'] ?? ''));
			if ($q !== '') {
				$sql .= " AND (E.empleado_nombre LIKE :q1 OR E.empleado_identificacion LIKE :q2 OR E.empleado_correo LIKE :q3 OR E.empleado_celular LIKE :q4)";
				foreach ([':q1', ':q2', ':q3', ':q4'] as $k) { $p[$k] = '%' . $q . '%'; }
			}
			$datos = $this->ejecutarConsulta($sql . " ORDER BY E.empleado_estado, E.empleado_nombre", $p)->fetchAll();

			$resumen = ['total' => count($datos), 'activos' => 0, 'inactivos' => 0, 'sinUsuario' => 0];
			foreach ($datos as $r) {
				$resumen[$r['empleado_estado'] === 'A' ? 'activos' : 'inactivos']++;
				if ($r['usuario_estado'] === null) { $resumen['sinUsuario']++; }
			}
			$puedeEditar = puede('editar', 'empleadoList');

			/* Crear el usuario de sistema de un empleado es competencia de
			   DigiSports Core; el enlace sale de aquí por comodidad, pero
			   sólo se ofrece a quien tenga acceso a ese módulo. */
			$accesoCore = usuario_tiene_modulo('core');

			$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

			$tabla = "";
			foreach ($datos as $rows) {
				$id     = (int)$rows['empleado_id'];
				$activo = $rows['empleado_estado'] === 'A';
				$nombre = preg_replace('/\s+/', ' ', trim(html_entity_decode((string)$rows['empleado_nombre'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));

				/* Foto, o las iniciales si no tiene. */
				$partes  = preg_split('/\s+/', $nombre);
				$inicial = mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1) . mb_substr($partes[1] ?? '', 0, 1));
				$imagen  = trim((string)$rows['empleado_foto']) !== ''
					? '<img src="' . $h(media_url('empleado', $rows['empleado_foto'])) . '" alt="" loading="lazy" width="40" height="40" class="ds-ficha__imagen">'
					: '<span class="ds-ficha__imagen ds-alumnos__inicial" aria-hidden="true">' . $h($inicial) . '</span>';

				$puesto = implode(' · ', array_filter([$h($rows['tipo']), $h($rows['especialidad'])], 'strlen'));

				/* Contacto: el celular llama y el correo abre el cliente de correo. */
				$celular = preg_replace('/\D/', '', (string)$rows['empleado_celular']);
				$correo  = trim((string)$rows['empleado_correo']);
				$contacto = ($celular !== '' ? '<div><a href="tel:' . $celular . '" class="text-decoration-none text-nowrap"><i class="fas fa-phone me-1 text-body-secondary" aria-hidden="true"></i>' . $h($rows['empleado_celular']) . '</a></div>' : '')
					. ($correo !== '' ? '<div class="small text-break"><a href="mailto:' . $h($correo) . '" class="text-decoration-none">' . $h($correo) . '</a></div>' : '');

				/* Acceso al sistema: el usuario de DigiSports Core, si lo tiene. */
				if ($rows['usuario_estado'] === 'A') {
					$acceso = '<span class="badge text-bg-success">Con acceso</span>';
				} elseif ($rows['usuario_estado'] === 'I') {
					$acceso = '<span class="badge text-bg-secondary">Usuario inactivo</span>';
				} else {
					$acceso = '<span class="text-body-secondary small">Sin usuario</span>'
						. ($accesoCore ? ' <a href="' . DS_HUB_URL . 'ds_core/admin/usuarioForm/?empleado=' . $id . '" class="btn btn-secondary btn-sm ms-1" target="_blank" rel="noopener" title="Crear su usuario en DigiSports Core"><i class="fas fa-user-plus me-1" aria-hidden="true"></i>Asignar</a>' : '');
				}

				$botones = '<a href="' . APP_URL . 'empleadoIE/' . $id . '/" class="btn btn-primary btn-sm ds-ficha__primario"><i class="fas fa-dollar-sign me-1" aria-hidden="true"></i>Honorarios</a>';
				/* Lo que el modal necesita (decodificado: el modal lo pone en
				   campos de texto, que no interpretan HTML). */
				$dec = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$datosModal = $puedeEditar ? json_encode([
					'id' => $id, 'sede' => (string)$rows['empleado_sedeid'], 'tipoid' => (string)$rows['empleado_tipoidentificacion'],
					'identificacion' => $dec($rows['empleado_identificacion']), 'nombre' => $nombre, 'correo' => $dec($rows['empleado_correo']),
					'celular' => $dec($rows['empleado_celular']), 'direccion' => $dec($rows['empleado_direccion']),
					'tipo' => (string)$rows['empleado_tipopersonalid'], 'especialidad' => (string)$rows['empleado_especialidadid'],
					'ingreso' => (string)$rows['empleado_fechaingreso'] === '0000-00-00' ? '' : (string)$rows['empleado_fechaingreso'],
					'genero' => (string)$rows['empleado_genero'], 'sueldo' => rtrim(rtrim(number_format((float)$rows['empleado_sueldo'], 2, '.', ''), '0'), '.'),
					'foto' => trim((string)$rows['empleado_foto']) !== '' ? media_url('empleado', $rows['empleado_foto']) : '',
				], JSON_UNESCAPED_UNICODE) : '';
				$botones .= $this->siPuede('editar', 'empleadoList',
					'<button type="button" class="btn btn-info btn-sm emp-editar" data-empleado="' . htmlspecialchars($datosModal, ENT_QUOTES, 'UTF-8') . '" title="Editar" aria-label="Editar a ' . $h($nombre) . '"><i class="fas fa-pen" aria-hidden="true"></i></button>'
					. '<form class="FormularioAjax" action="' . APP_URL . 'app/ajax/empleadoAjax.php" method="POST" autocomplete="off">
						<input type="hidden" name="modulo_empleado" value="actualizarestado">
						<input type="hidden" name="empleado_id" value="' . $id . '">
						<button type="submit" class="btn btn-sm ' . ($activo ? 'btn-secondary' : 'btn-success') . '" title="' . ($activo ? 'Inactivar' : 'Activar') . '" aria-label="' . ($activo ? 'Inactivar' : 'Activar') . ' a ' . $h($nombre) . '"><i class="fas ' . ($activo ? 'fa-user-slash' : 'fa-user-check') . '" aria-hidden="true"></i></button>
					</form>');
				$botones .= $this->siPuede('eliminar', 'empleadoList',
					'<form class="FormularioAjax" action="' . APP_URL . 'app/ajax/empleadoAjax.php" method="POST" autocomplete="off">
						<input type="hidden" name="modulo_empleado" value="eliminar">
						<input type="hidden" name="empleado_id" value="' . $id . '">
						' . ds_boton_eliminar('a ' . $nombre) . '
					</form>');

				$tabla .= '
					<tr>
						<td class="ds-ficha__principal" data-order="' . $h($nombre) . '">
							<div class="ds-ficha__con-imagen">' . $imagen . '
								<div class="min-w-0">
									<div class="ds-ficha__nombre">' . $h($nombre) . '</div>
									<div class="ds-ficha__meta"><i class="fas fa-id-card" aria-hidden="true"></i> ' . $h($rows['empleado_identificacion']) . ($puesto !== '' ? ' · ' . $puesto : '') . '</div>
								</div>
							</div>
						</td>
						<td class="ds-ficha__dato ds-col-opcional" data-etiqueta="Sede">' . $h($rows['sede_nombre']) . '</td>
						<td class="ds-ficha__dato" data-etiqueta="Contacto">' . ($contacto !== '' ? $contacto : '<span class="text-body-secondary">—</span>') . '</td>
						<td class="ds-ficha__dato" data-etiqueta="Acceso al sistema">' . $acceso . '</td>
						<td class="ds-ficha__estado" data-order="' . ($activo ? '0' : '1') . '"><span class="badge ' . ($activo ? 'text-bg-success' : 'text-bg-secondary') . '">' . ($activo ? 'Activo' : 'Inactivo') . '</span></td>
						<td class="ds-tabla-acciones ds-ficha__acciones"><div class="ds-ficha__botones">' . $botones . '</div></td>
					</tr>';
			}
			return $tabla;
		}

		public function OptionTipoIdentificacion($tipoidentificacion){
			$option="";

			$consulta_datos="SELECT C.catalogo_valor, C.catalogo_descripcion 
								FROM general_tabla_catalogo C
								INNER JOIN general_tabla T on T.tabla_id = C.catalogo_tablaid
								WHERE T.tabla_nombre = 'tipo_documento'";	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				if($tipoidentificacion == $rows['catalogo_valor']){
					$option.='<option value='.$rows['catalogo_valor'].' selected="selected">'.$rows['catalogo_descripcion'].'</option>';	
				}else{
					$option.='<option value='.$rows['catalogo_valor'].'>'.$rows['catalogo_descripcion'].'</option>';	
				}
			}
			return $option;
		}

		public function OptionEspecialidad($especialidadid){
			$option ='<option value=0> Seleccione la especialidad</option>';
			$consulta_datos="SELECT C.catalogo_valor, C.catalogo_descripcion 
								FROM general_tabla_catalogo C
								INNER JOIN general_tabla T on T.tabla_id = C.catalogo_tablaid
								WHERE T.tabla_nombre = 'especialidad_empleado'
									AND T.tabla_estado = 'A'
									AND C.catalogo_estado = 'A'";	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				if($especialidadid == $rows['catalogo_valor']){
					$option.='<option value='.$rows['catalogo_valor'].' selected="selected">'.$rows['catalogo_descripcion'].'</option>';	
				}else{
					$option.='<option value='.$rows['catalogo_valor'].'>'.$rows['catalogo_descripcion'].'</option>';	
				}
			}
			return $option;
		}

		public function actualizarEmpleadoControlador(){

			$empleadoid=$this->limpiarCadena($_POST['empleado_id']);

			# Verificando existencia de empleado #
			$empleado=$this->ejecutarConsulta("SELECT * FROM sujeto_empleado WHERE empleado_id = :id", [':id' => (int)$empleadoid]);
			if($empleado->rowCount()<=0){	
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error",
					"texto"=>"El empleado no se encuentra en el sistema",
					"icono"=>"error"
				];
				return json_encode($alerta);		    
			}else{
				$empleado=$empleado->fetch();
			}	
			
			# Almacenando datos#
			$empleado_sedeid 			= $this->limpiarCadena($_POST['empleado_sedeid']);
			$empleado_tipoidentificacion= $this->limpiarCadena($_POST['empleado_tipoidentificacion']);
			$empleado_identificacion	= $this->limpiarCadena($_POST['empleado_identificacion']);
			$empleado_nombre			= $this->limpiarCadena($_POST['empleado_nombre']);
			$empleado_correo			= $this->limpiarCadena($_POST['empleado_correo']);		    		    
			$empleado_celular			= $this->limpiarCadena($_POST['empleado_celular']);
			$empleado_direccion			= $this->limpiarCadena($_POST['empleado_direccion']);
			$empleado_tipopersonalid 	= $this->limpiarCadena($_POST['empleado_tipopersonalid']);
			$empleado_fechaingreso		= $this->limpiarCadena($_POST['empleado_fechaingreso']);
			$empleado_sueldo			= $this->limpiarCadena($_POST['empleado_sueldo']);
			$empleado_genero 			= $this->limpiarCadena($_POST['empleado_genero']);

			$empleado_sueldo = str_replace(['$', ',', ' '], '', $empleado_sueldo);

			# Verificando campos obligatorios #
			if($empleado_identificacion=="" || $empleado_nombre=="" || $empleado_celular=="" || $empleado_correo==""){
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);
			}

			# Verificando campos obligatorios #
			if($empleado_tipopersonalid == "TPP"){
				$empleado_especialidadid = $this->limpiarCadena($_POST['empleado_especialidadid'] ?? '');
			}else{				
				$empleado_especialidadid = "";
			}

			$empleado_datos_reg=[
				[
					"campo_nombre"=>"empleado_sedeid",
					"campo_marcador"=>":Sede",
					"campo_valor"=>$empleado_sedeid
				],
				[
					"campo_nombre"=>"empleado_tipoidentificacion",
					"campo_marcador"=>":TipoIdentificacion",
					"campo_valor"=>$empleado_tipoidentificacion
				],
				[
					"campo_nombre"=>"empleado_identificacion",
					"campo_marcador"=>":Identificacion",
					"campo_valor"=>$empleado_identificacion
				],
				[
					"campo_nombre"=>"empleado_nombre",
					"campo_marcador"=>":Nombre",
					"campo_valor"=>$empleado_nombre
				],				
				[
					"campo_nombre"=>"empleado_correo",
					"campo_marcador"=>":Correo",
					"campo_valor"=>$empleado_correo
				],				
				[
					"campo_nombre"=>"empleado_celular",
					"campo_marcador"=>":Celular",
					"campo_valor"=>$empleado_celular
				],
				[
					"campo_nombre"=>"empleado_direccion",
					"campo_marcador"=>":Direccion",
					"campo_valor"=>$empleado_direccion
				],		
				[
					"campo_nombre"=>"empleado_tipopersonalid",
					"campo_marcador"=>":TipoPersonal",
					"campo_valor"=>$empleado_tipopersonalid
				],	
				[
					"campo_nombre"=>"empleado_especialidadid",
					"campo_marcador"=>":Especialidad",
					"campo_valor"=>$empleado_especialidadid
				],
				[
					"campo_nombre"=>"empleado_fechaingreso",
					"campo_marcador"=>":Fechaingreso",
					"campo_valor"=>$empleado_fechaingreso
				],
				[
					"campo_nombre"=>"empleado_genero",
					"campo_marcador"=>":Genero",
					"campo_valor"=>$empleado_genero
				],
				[
					"campo_nombre"=>"empleado_sueldo",
					"campo_marcador"=>":Sueldo",
					"campo_valor"=>$empleado_sueldo
				]
			];
			
			# Directorio de imagenes #
			$img_dir="../views/imagenes/fotos/empleado/";
			$codigo=rand(0,100);

			# Comprobar si se selecciono una imagen #
			if($_FILES['empleado_foto']['name']!="" && $_FILES['empleado_foto']['size']>0){

				# Creando directorio #
				if(!file_exists($img_dir)){
					if(!mkdir($img_dir,0777)){
						$alerta=[
							"tipo"=>"simple",
							"titulo"=>"Error",
							"texto"=>"Error al crear el directorio",
							"icono"=>"error"
						];
						return json_encode($alerta);
					} 
				}

				# Verificando formato de imagenes #
				if(mime_content_type($_FILES['empleado_foto']['tmp_name'])!="image/jpeg" && mime_content_type($_FILES['empleado_foto']['tmp_name'])!="image/png"){
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Error",
						"texto"=>"La imagen que ha seleccionado es de un formato no permitido",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}

				# Verificando peso de imagen #
				if(($_FILES['empleado_foto']['size']/1024)>4000){
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Error",
						"texto"=>"Imagen seleccionada supera el peso permitido 4MB",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}

				# Nombre de la foto #
				$foto=str_ireplace(" ","_",$empleado_identificacion);
				$foto=$foto."_".$codigo;

				# Extension de la imagen #
				switch(mime_content_type($_FILES['empleado_foto']['tmp_name'])){
					case 'image/jpeg':
						$foto=$foto.".jpg";
					break;
					case 'image/png':
						$foto=$foto.".png";
					break;
				}

				$maxWidth = 800;
				$maxHeight = 600;

				chmod($img_dir,0777);
				$inputFile = ($_FILES['empleado_foto']['tmp_name']);
					$outputFile = $img_dir.$foto;

				# Moviendo imagen al directorio #
				//if(!move_uploaded_file($_FILES['alumno_foto']['tmp_name'],$img_dir.$foto)){
				if ($this->resizeImageGD($inputFile, $maxWidth, $maxHeight, $outputFile)) {
					
				}else{
					$alerta=[
						"tipo"=>"simple",
						"titulo"=>"Ocurrió un error",
						"texto"=>"No es posible subir la imagen al sistema en este momento",
						"icono"=>"error"
					];
					return json_encode($alerta);
				}

				# Eliminando imagen anterior #
				if(is_file($img_dir.$empleado['empleado_foto']) && $empleado['empleado_foto']!=$foto){
					chmod($img_dir.$empleado['empleado_foto'], 0777);
					unlink($img_dir.$empleado['empleado_foto']);
				}	

				$empleado_datos_reg[] = [
					"campo_nombre"=>"empleado_foto",
					"campo_marcador"=>":Foto",
					"campo_valor"=>$foto
				];
			}

			$condicion=[
				"condicion_campo"=>"empleado_id",
				"condicion_marcador"=>":Empleadoid",
				"condicion_valor"=>$empleadoid
			];

			if($this->actualizarDatos("sujeto_empleado",$empleado_datos_reg,$condicion)){					
				
				$alerta=[
					"tipo"=>"redireccionar",
					"url"=>APP_URL.'empleadoList/',
					"titulo"=>"Empleado actualizado",
					"texto"=>"El empleado ".$empleado_nombre." se actualizó correctamente",
					"icono"=>"success"
				];
			}else{				
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible actualizar el empleado, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
        }

		public function actualizarEstadoEmpleadoControlador(){
			$empleado_id=$this->limpiarCadena($_POST['empleado_id']);

			# Verificando usuario #
		    $datos=$this->ejecutarConsulta("SELECT * FROM sujeto_empleado WHERE empleado_id = :id", [':id' => (int)$empleado_id]);
		    if($datos->rowCount()<=0){
		        $alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error",
					"texto"=>"El empleado no se encuentra en el sistema",
					"icono"=>"error"
				];
				return json_encode($alerta);
		    }else{
		    	$datos=$datos->fetch();
		    }
			if($datos['empleado_estado']=='A'){
				$estadoA = 'I';
			}else{
				$estadoA = 'A';
			}
            $empleado_datos_up=[
				[
					"campo_nombre"=>"empleado_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=> $estadoA
				]
			];
			$condicion=[
				"condicion_campo"=>"empleado_id",
				"condicion_marcador"=>":Empleadoid",
				"condicion_valor"=>$empleado_id
			];

			if($this->actualizarDatos("sujeto_empleado",$empleado_datos_up,$condicion)){

				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Estado actualizado correctamente",
					"texto"=>"El estado del empleado ".$datos['empleado_nombre']." fue actualizado correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error inesperado",
					"texto"=>"No hemos podido actualizar el estado del empleado ".$datos['empleado_nombre']." por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function eliminarEmpleadoControlador(){

			$empleado_id=$this->limpiarCadena($_POST['empleado_id']);

			# Verificando usuario #
			$datos=$this->ejecutarConsulta("SELECT * FROM sujeto_empleado WHERE empleado_id = :id", [':id' => (int)$empleado_id]);
			if($datos->rowCount()<=0){
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error",
					"texto"=>"El empleado no se encuentra en el sistema",
					"icono"=>"error"
				];
				return json_encode($alerta);
			}else{
				$datos=$datos->fetch();
			}
			if($datos['empleado_estado']=='A' || $datos['empleado_estado']=='I'){
				$estadoA = 'E';
			}else{
				$estadoA = 'X';
			}
			$empleado_datos_up=[
				[
					"campo_nombre"=>"empleado_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=> $estadoA
				]
			];
			$condicion=[
				"condicion_campo"=>"empleado_id",
				"condicion_marcador"=>":Empleadoid",
				"condicion_valor"=>$empleado_id
			];

			if($this->actualizarDatos("sujeto_empleado",$empleado_datos_up,$condicion)){

				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"El empleado fue eliminado correctamente",
					"texto"=>"El empleado ".$datos['empleado_nombre']." fue eliminado correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error inesperado",
					"texto"=>"No hemos podido eliminar el empleado ".$datos['empleado_nombre']." por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function listarTipoPersonal($ingreso_tipopersonalid){
			$option="";

			$consulta_datos="SELECT * FROM general_tabla, general_tabla_catalogo WHERE tabla_id = catalogo_tablaid AND tabla_nombre = 'tipo_personal' AND catalogo_estado = 'A'";	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){	
                if($ingreso_tipopersonalid == $rows['catalogo_valor']){	
					$option.='<option value='.$rows['catalogo_valor'].' selected="selected">'.$rows['catalogo_descripcion'].'</option>';
				}else{		
				$option.='<option value='.$rows['catalogo_valor'].'>'.$rows['catalogo_descripcion'].'</option>';	
                }				
			}
			return $option;
		}

		/*==================================================================
		| Honorarios de empleados (vista empleadoIE) · rediseño 2026-11-28
		|==================================================================
		| CADA PAGO SABE SU MES. ingreso_aniomes (AAAAMM, migración 105) es el
		| mes de honorarios al que corresponde. ingreso_periodo se sigue
		| escribiendo («Noviembre / 2026») porque los reportes lo muestran;
		| antes era lo único que había, texto libre, y no servía para contar.
		|
		| TRES TIPOS DE PAGO
		|   TIH  Pago honorarios      cierra el mes. Se propone lo que falta:
		|                             honorarios de la ficha − anticipos del mes.
		|   TIA  Anticipo honorarios  se entrega hoy y se descuenta en N meses:
		|                             una fila por mes con su cuota, todas con la
		|                             fecha de pago real. Los reportes de egresos
		|                             suman por ingreso_fechapago, así que la caja
		|                             sigue cuadrando: el día del anticipo sale
		|                             el total, repartido en sus meses.
		|   TIP  Pago personalizado   cualquier otro pago (bono, horas extra…):
		|                             no cuenta para los honorarios del mes.
		|
		| MESES PENDIENTES. Desde el primer mes con pago de honorarios o
		| anticipo (o el mes de ingreso, si aún no tiene ninguno) hasta el mes
		| en curso, los que no tienen un «Pago honorarios». Se mira como mucho
		| HON_MESES_ATRAS meses: con fechas de ingreso antiguas y sin pagos en
		| el sistema, la lista no terminaría nunca. Lo pendiente de cada mes es
		| honorarios − anticipos, con los honorarios ACTUALES de la ficha.
		|
		| FORMAS DE PAGO. El catálogo forma_pago es el mismo de los pagos de
		| alumnos, así que no se desactiva nada: aquí sólo se ofrecen tres. Un
		| pago antiguo con otra forma la conserva al editarlo.
		*/

		private const HON_TIPOS      = ['TIH' => 'Pago honorarios', 'TIA' => 'Anticipo honorarios', 'TIP' => 'Pago personalizado'];
		private const HON_FORMAS     = ['FEF', 'FTL', 'FTP'];
		private const HON_CUOTAS_MAX = 12;
		private const HON_MESES_ATRAS = 24;
		/* Hasta este día del mes, lo que se paga es del mes anterior (el trabajado). */
		private const HON_DIAS_MES_ANTERIOR = 10;
		private const HON_MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
		                           'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
		private const HON_IMG_DIR = '../views/imagenes/ingresos/';

		/** Anticipos del mes que descontó el último «Pago honorarios» validado (para el mensaje). */
		private float $honAnticipoMes = 0.0;

		/** «Noviembre / 2026» a partir de 202611. */
		public static function mesTexto(int $aniomes): string {
			return (self::HON_MESES[$aniomes % 100] ?? '?') . ' / ' . intdiv($aniomes, 100);
		}

		/** El mes $n meses después de $aniomes (AAAAMM). */
		public static function mesMas(int $aniomes, int $n): int {
			$t = intdiv($aniomes, 100) * 12 + ($aniomes % 100 - 1) + $n;
			return intdiv($t, 12) * 100 + ($t % 12) + 1;
		}

		/** Texto guardado con limpiarCadena(), listo para pintarlo. */
		private function hon_h($v): string {
			return htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
		}

		private function hon_dinero($v): string {
			return '$' . number_format((float)$v, 2, '.', ',');
		}

		private function hon_error(string $texto, string $titulo = 'No se pudo guardar'): string {
			return json_encode(['tipo' => 'simple', 'titulo' => $titulo, 'texto' => $texto, 'icono' => 'error']);
		}

		public function BuscarEmpleado($empleadoid){
			$consulta_datos="SELECT C.catalogo_valor, C.catalogo_descripcion AS Especialidad,
                                CASE WHEN empleado_estado = 'A' THEN 'Activo' WHEN empleado_estado = 'I' THEN 'Inactivo' ELSE 'Sin definir' END estado,
                                empleado_identificacion as identificacion, T.catalogo_descripcion AS tipo_personal, S.sede_nombre, P.*
                                FROM sujeto_empleado P
                                LEFT JOIN general_tabla_catalogo C ON P.empleado_especialidadid = C.catalogo_valor
                                LEFT JOIN general_tabla_catalogo T ON P.empleado_tipopersonalid = T.catalogo_valor
                                LEFT JOIN general_sede S ON S.sede_id = P.empleado_sedeid
								WHERE P.empleado_id = :empleado";
			$datos = $this->ejecutarConsulta($consulta_datos, [':empleado' => (int)$empleadoid]);
			return $datos;
		}

		/** Formas de pago para los botones del formulario: [código => texto]; incluye la antigua del pago que se edita. */
		public function formasPagoHonorarios(string $actual = ''): array {
			$lista = implode("','", self::HON_FORMAS);
			$filas = $this->ejecutarConsulta(
				"SELECT C.catalogo_valor, C.catalogo_descripcion
				   FROM general_tabla_catalogo C
				   JOIN general_tabla T ON T.tabla_id = C.catalogo_tablaid AND T.tabla_nombre = 'forma_pago'
				  WHERE (C.catalogo_estado = 'A' AND C.catalogo_valor IN ('$lista')) OR C.catalogo_valor = :actual
				  ORDER BY FIELD(C.catalogo_valor, '$lista') = 0, FIELD(C.catalogo_valor, '$lista')",
				[':actual' => $actual])->fetchAll();
			$formas = [];
			foreach ($filas as $f) {
				$formas[$f['catalogo_valor']] = html_entity_decode((string)$f['catalogo_descripcion'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			}
			return $formas;
		}

		/** Opciones de forma de pago: las tres de honorarios (y la del pago que se edita). */
        public function listarOptionPago($ingreso_formapagoid){
			$filas = $this->ejecutarConsulta(
				"SELECT C.catalogo_valor, C.catalogo_descripcion
				   FROM general_tabla_catalogo C
				   JOIN general_tabla T ON T.tabla_id = C.catalogo_tablaid AND T.tabla_nombre = 'forma_pago'
				  WHERE (C.catalogo_estado = 'A' AND C.catalogo_valor IN ('" . implode("','", self::HON_FORMAS) . "'))
				     OR C.catalogo_valor = :actual
				  ORDER BY FIELD(C.catalogo_valor, '" . implode("','", self::HON_FORMAS) . "') = 0, FIELD(C.catalogo_valor, '" . implode("','", self::HON_FORMAS) . "')",
				[':actual' => (string)$ingreso_formapagoid])->fetchAll();

			$option = '';
			foreach ($filas as $f) {
				$sel = $f['catalogo_valor'] === (string)$ingreso_formapagoid ? ' selected' : '';
				$option .= '<option value="' . $this->hon_h($f['catalogo_valor']) . '"' . $sel . '>' . $this->hon_h($f['catalogo_descripcion']) . '</option>';
			}
			return $option;
		}

		/** Opciones de tipo de pago: los tres de honorarios (y el del pago antiguo que se edita). */
        public function listarTipoIngreso($ingreso_tipoingresoid){
			$tipos = self::HON_TIPOS;
			$actual = (string)$ingreso_tipoingresoid;
			if ($actual !== '' && !isset($tipos[$actual])) {
				$desc = $this->ejecutarConsulta("SELECT catalogo_descripcion FROM general_tabla_catalogo WHERE catalogo_valor = :v",
				                                [':v' => $actual])->fetchColumn();
				$tipos[$actual] = $desc !== false ? html_entity_decode((string)$desc, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $actual;
			}
			$option = '';
			foreach ($tipos as $valor => $texto) {
				$sel = $valor === $actual ? ' selected' : '';
				$option .= '<option value="' . $this->hon_h($valor) . '"' . $sel . '>' . $this->hon_h($texto) . '</option>';
			}
			return $option;
		}

		/** Tipos de pago para los botones del formulario: [código => texto]; incluye el antiguo del pago que se edita. */
		public function tiposPagoHonorarios(string $actual = ''): array {
			$tipos = self::HON_TIPOS;
			if ($actual !== '' && !isset($tipos[$actual])) {
				$desc = $this->ejecutarConsulta("SELECT catalogo_descripcion FROM general_tabla_catalogo WHERE catalogo_valor = :v",
				                                [':v' => $actual])->fetchColumn();
				$tipos[$actual] = $desc !== false ? html_entity_decode((string)$desc, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $actual;
			}
			return $tipos;
		}

		/**
		 * Estado de los honorarios de un empleado, mes a mes.
		 *
		 *   sueldo      honorarios de la ficha (empleado_sueldo)
		 *   meses       [AAAAMM => [honorario, anticipo, personalizado, cerrado]]
		 *               sólo los meses que tienen algún pago
		 *   pendientes  [[mes, texto, anticipo, pendiente], …] del más antiguo al más reciente
		 *   total       suma de lo pendiente
		 *   sugerido    el mes que se propone para el próximo pago
		 *
		 * $excluir deja fuera un pago (el que se está editando) para validar
		 * como si no existiera.
		 */
		public function honorariosEmpleado(int $empleadoid, int $excluir = 0): array {
			$e = $this->ejecutarConsulta(
				"SELECT empleado_sueldo, empleado_fechaingreso, empleado_estado FROM sujeto_empleado WHERE empleado_id = :e",
				[':e' => $empleadoid])->fetch();

			$hoy = (int)date('Ym');
			$r = ['sueldo' => 0.0, 'meses' => [], 'pendientes' => [], 'total' => 0.0, 'sugerido' => $hoy, 'trabajado' => $hoy, 'hoy' => $hoy];
			if (!$e) { return $r; }
			$sueldo = round((float)$e['empleado_sueldo'], 2);
			$r['sueldo'] = $sueldo;

			$filas = $this->ejecutarConsulta(
				"SELECT ingreso_aniomes AS mes, ingreso_tipoingresoid AS tipo, SUM(ingreso_valor) AS total
				   FROM empleado_ingreso
				  WHERE ingreso_empleadoid = :e AND ingreso_estado <> 'E' AND ingreso_aniomes IS NOT NULL AND ingreso_id <> :x
				  GROUP BY ingreso_aniomes, ingreso_tipoingresoid",
				[':e' => $empleadoid, ':x' => $excluir])->fetchAll();

			$meses = [];
			foreach ($filas as $f) {
				$m = (int)$f['mes'];
				$meses[$m] ??= ['honorario' => 0.0, 'anticipo' => 0.0, 'personalizado' => 0.0, 'cerrado' => false];
				if ($f['tipo'] === 'TIH')     { $meses[$m]['honorario'] += (float)$f['total']; $meses[$m]['cerrado'] = true; }
				elseif ($f['tipo'] === 'TIA') { $meses[$m]['anticipo']  += (float)$f['total']; }
				else                          { $meses[$m]['personalizado'] += (float)$f['total']; }
			}
			/* Cada anticipo del mes, para decir cuál se descuenta al pagar los honorarios. */
			$anticipos = $this->ejecutarConsulta(
				"SELECT ingreso_aniomes AS mes, ingreso_valor AS valor, ingreso_concepto AS concepto, ingreso_fechapago AS fecha
				   FROM empleado_ingreso
				  WHERE ingreso_empleadoid = :e AND ingreso_estado <> 'E' AND ingreso_tipoingresoid = 'TIA'
				    AND ingreso_aniomes IS NOT NULL AND ingreso_id <> :x
				  ORDER BY ingreso_aniomes, ingreso_id",
				[':e' => $empleadoid, ':x' => $excluir])->fetchAll();
			foreach ($anticipos as $a) {
				$meses[(int)$a['mes']]['detalle'][] = [
					'valor'    => round((float)$a['valor'], 2),
					'concepto' => html_entity_decode((string)$a['concepto'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
					'fecha'    => $a['fecha'] ? date('d/m/Y', strtotime($a['fecha'])) : '',
				];
			}

			ksort($meses);
			$r['meses'] = $meses;

			/* Desde cuándo se cuentan los meses. */
			$conHonorarios = array_keys(array_filter($meses, static fn ($x) => $x['cerrado'] || $x['anticipo'] > 0));
			$fIngreso = (string)$e['empleado_fechaingreso'];
			$mesIngreso = preg_match('/^(\d{4})-(\d{2})/', $fIngreso, $p) && (int)$p[1] > 1900 ? (int)($p[1] . $p[2]) : $hoy;
			$inicio = $conHonorarios ? min($conHonorarios) : $mesIngreso;
			$inicio = max($inicio, self::mesMas($hoy, -self::HON_MESES_ATRAS + 1));

			/* Un empleado inactivo no acumula meses nuevos: se revisa sólo hasta su último pago. */
			$fin = $e['empleado_estado'] === 'A' ? $hoy : ($conHonorarios ? min($hoy, max($conHonorarios)) : 0);

			for ($m = $inicio; $m <= $fin; $m = self::mesMas($m, 1)) {
				$x = $meses[$m] ?? ['anticipo' => 0.0, 'cerrado' => false];
				if ($x['cerrado']) { continue; }
				$pend = round(max(0, $sueldo - $x['anticipo']), 2);
				if ($pend <= 0 && $sueldo > 0) { continue; }
				$r['pendientes'][] = ['mes' => $m, 'texto' => self::mesTexto($m), 'anticipo' => round($x['anticipo'], 2), 'pendiente' => $pend];
				$r['total'] += $pend;
			}
			$r['total'] = round($r['total'], 2);

			/*
			| El mes TRABAJADO, el que se propone para un pago personalizado o un
			| anticipo: el mes en curso; el anterior en los primeros días del mes
			| (se paga lo trabajado) o si sus honorarios siguen pendientes (pagos
			| atrasados). El pendiente más antiguo, en cambio, es para honorarios.
			*/
			$anterior = self::mesMas($hoy, -1);
			$anteriorPendiente = in_array($anterior, array_column($r['pendientes'], 'mes'), true);
			$r['trabajado'] = ((int)date('j') <= self::HON_DIAS_MES_ANTERIOR || $anteriorPendiente) ? $anterior : $hoy;

			/* El mes propuesto: el pendiente más antiguo; si no hay, el primero sin pagar desde hoy. */
			if ($r['pendientes']) {
				$r['sugerido'] = $r['pendientes'][0]['mes'];
			} else {
				$m = $hoy;
				while (!empty($meses[$m]['cerrado'])) { $m = self::mesMas($m, 1); }
				$r['sugerido'] = $m;
			}
			return $r;
		}

		/**
		 * Lee y valida el formulario de pago. Devuelve los datos limpios o, si
		 * algo falla, la alerta JSON para devolver tal cual.
		 *
		 * $actual es la fila que se edita (null al registrar): conserva su tipo
		 * o su forma de pago si son de los antiguos y no se cambian.
		 */
		private function leerPagoHonorarios(?array $actual): array|string {
			$tipo  = (string)($_POST['ingreso_tipoingresoid'] ?? '');
			$forma = (string)($_POST['ingreso_formapagoid'] ?? '');

			if (!isset(self::HON_TIPOS[$tipo]) && !($actual && $tipo === $actual['ingreso_tipoingresoid'])) {
				return $this->hon_error('Elija el tipo de pago: honorarios, anticipo o personalizado.');
			}
			if (!in_array($forma, self::HON_FORMAS, true) && !($actual && $forma === $actual['ingreso_formapagoid'])) {
				return $this->hon_error('Elija la forma de pago: efectivo, transferencia Banco de Loja o Banco Pichincha.');
			}

			if (!preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['ingreso_mes'] ?? ''), $p) || (int)$p[2] < 1 || (int)$p[2] > 12 || (int)$p[1] < 2000 || (int)$p[1] > 2100) {
				return $this->hon_error('Elija el mes de honorarios al que corresponde el pago.');
			}
			$aniomes = (int)($p[1] . $p[2]);

			$valorTxt = str_replace(['$', ' '], '', (string)($_POST['ingreso_valor'] ?? ''));
			$valorTxt = str_replace(',', '.', $valorTxt);
			if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $valorTxt) || (float)$valorTxt <= 0) {
				return $this->hon_error('Escriba un valor mayor que cero, como 280 o 280.50.');
			}
			$valor = round((float)$valorTxt, 2);

			$fechas = [];
			foreach (['ingreso_fechapago' => 'de pago', 'ingreso_fechafactura' => 'de la factura'] as $campo => $nombre) {
				$f = (string)($_POST[$campo] ?? '');
				$d = DateTime::createFromFormat('!Y-m-d', $f);
				if (!$d || $d->format('Y-m-d') !== $f) { return $this->hon_error("Elija la fecha $nombre."); }
				$fechas[$campo] = $f;
			}

			$cuotas = 1;
			if ($tipo === 'TIA' && !$actual) {
				$cuotas = (int)($_POST['ingreso_cuotas'] ?? 0);
				if ($cuotas < 1 || $cuotas > self::HON_CUOTAS_MAX) {
					return $this->hon_error('Elija en cuántos meses se descuenta el anticipo (de 1 a ' . self::HON_CUOTAS_MAX . ').');
				}
			}

			$concepto = trim(mb_substr(trim((string)($_POST['ingreso_concepto'] ?? '')), 0, 150));
			if ($concepto === '') {
				/* El anticipo no lleva mes: cada cuota se rotula «cuota k de N» y su mes ya es el de la fila. */
				$concepto = $tipo === 'TIA' ? self::HON_TIPOS[$tipo] : (self::HON_TIPOS[$tipo] ?? 'Pago') . ' ' . self::mesTexto($aniomes);
			}

			return ['tipo' => $tipo, 'forma' => $forma, 'aniomes' => $aniomes, 'valor' => $valor, 'cuotas' => $cuotas,
			        'fechapago' => $fechas['ingreso_fechapago'], 'fechafactura' => $fechas['ingreso_fechafactura'],
			        'concepto' => $concepto];
		}

		/**
		 * Reglas de honorarios sobre los datos ya leídos. Devuelve el reparto
		 * [[mes, valor], …] (una fila salvo el anticipo) o la alerta JSON.
		 */
		private function repartoHonorarios(int $empleadoid, array $d, int $excluir = 0): array|string {
			$hon = $this->honorariosEmpleado($empleadoid, $excluir);
			$meses = $hon['meses'];

			if ($d['tipo'] === 'TIH') {
				if (!empty($meses[$d['aniomes']]['cerrado'])) {
					return $this->hon_error('Los honorarios de ' . self::mesTexto($d['aniomes']) . ' ya están pagados. Si hay que corregir ese pago, edítelo en «Pagos realizados».');
				}
				/* Los anticipos del mes ya se entregaron: se restan de los
				   honorarios y el pago sólo cubre la diferencia. Sin este tope
				   se podía pagar el mes completo y el anticipo se perdía. */
				$anticipo = round($meses[$d['aniomes']]['anticipo'] ?? 0, 2);
				$this->honAnticipoMes = $anticipo;
				if ($anticipo > 0 && $hon['sueldo'] > 0) {
					$falta = round(max(0, $hon['sueldo'] - $anticipo), 2);
					if ($d['valor'] > $falta + 0.004) {
						return $this->hon_error(self::mesTexto($d['aniomes']) . ' tiene un anticipo de ' . $this->hon_dinero($anticipo)
							. ' que se descuenta de los honorarios (' . $this->hon_dinero($hon['sueldo']) . '): el pago no puede pasar de '
							. $this->hon_dinero($falta) . '. Si es un pago adicional, regístrelo como «Pago personalizado».',
							'Hay un anticipo por descontar');
					}
				}
				return [[$d['aniomes'], $d['valor']]];
			}

			if ($d['tipo'] !== 'TIA') {
				return [[$d['aniomes'], $d['valor']]];
			}

			/* Anticipo: cuotas iguales en centavos; la última absorbe el redondeo. */
			$n = $d['cuotas'];
			$centavos = (int)round($d['valor'] * 100);
			$base = intdiv($centavos, $n);
			$reparto = [];
			for ($i = 0; $i < $n; $i++) {
				$mes = self::mesMas($d['aniomes'], $i);
				$cuota = ($i === $n - 1 ? $centavos - $base * ($n - 1) : $base) / 100;
				if ($cuota <= 0) {
					return $this->hon_error('El anticipo es demasiado pequeño para repartirlo en ' . $n . ' meses.');
				}
				if (!empty($meses[$mes]['cerrado'])) {
					return $this->hon_error('Los honorarios de ' . self::mesTexto($mes) . ' ya están pagados: el anticipo no se puede descontar de ese mes. Elija otro mes de inicio o menos meses.');
				}
				$libre = round($hon['sueldo'] - ($meses[$mes]['anticipo'] ?? 0), 2);
				if ($hon['sueldo'] > 0 && $cuota > $libre + 0.004) {
					return $this->hon_error('En ' . self::mesTexto($mes) . ' quedan ' . $this->hon_dinero(max(0, $libre))
						. ' de honorarios por pagar y la cuota sería de ' . $this->hon_dinero($cuota) . '. Reparta el anticipo en más meses o baje el valor.');
				}
				$reparto[] = [$mes, $cuota];
			}
			return $reparto;
		}

		/**
		 * Sube la factura o el comprobante. ['ok' => true, 'nombre' => ''] si
		 * no se eligió archivo; ['ok' => false, 'alerta' => json] si falla.
		 *
		 * El nombre lleva un sufijo aleatorio de 6 caracteres: antes era
		 * rand(0,100) y dos pagos del mismo empleado podían pisarse la imagen.
		 */
		private function subirImagenIngreso(string $campo, string $prefijo, int $empleadoid): array {
			$f = $_FILES[$campo] ?? null;
			if (!$f || ($f['name'] ?? '') === '' || (int)($f['size'] ?? 0) <= 0) {
				return ['ok' => true, 'nombre' => ''];
			}
			if (!file_exists(self::HON_IMG_DIR) && !mkdir(self::HON_IMG_DIR, 0777)) {
				return ['ok' => false, 'alerta' => $this->hon_error('No se pudo crear la carpeta de imágenes.')];
			}
			$mime = mime_content_type($f['tmp_name']);
			if ($mime !== 'image/jpeg' && $mime !== 'image/png') {
				return ['ok' => false, 'alerta' => $this->hon_error('La factura y el comprobante tienen que ser imágenes JPG o PNG.')];
			}
			if ($f['size'] / 1024 > 3000) {
				return ['ok' => false, 'alerta' => $this->hon_error('La imagen supera los 3 MB permitidos.')];
			}
			$nombre = $prefijo . $empleadoid . '_' . bin2hex(random_bytes(3)) . ($mime === 'image/png' ? '.png' : '.jpg');
			if (!$this->resizeImageGD($f['tmp_name'], 800, 600, self::HON_IMG_DIR . $nombre)) {
				return ['ok' => false, 'alerta' => $this->hon_error('No es posible subir la imagen en este momento.')];
			}
			return ['ok' => true, 'nombre' => $nombre];
		}

		/** Borra una imagen de ingreso si ningún otro pago la usa. */
		private function borrarImagenIngreso(string $nombre, int $ingresoid): void {
			if ($nombre === '' || !is_file(self::HON_IMG_DIR . $nombre)) { return; }
			$otros = (int)$this->ejecutarConsulta(
				"SELECT COUNT(*) FROM empleado_ingreso WHERE ingreso_id <> :id AND (ingreso_factura = :n OR ingreso_comprobante = :n2)",
				[':id' => $ingresoid, ':n' => $nombre, ':n2' => $nombre])->fetchColumn();
			if ($otros === 0) { @unlink(self::HON_IMG_DIR . $nombre); }
		}

		public function registrarIngreso(){
			$empleadoid = (int)($_POST['ingreso_empleadoid'] ?? 0);
			$existe = $this->ejecutarConsulta("SELECT COUNT(*) FROM sujeto_empleado WHERE empleado_id = :e", [':e' => $empleadoid])->fetchColumn();
			if (!(int)$existe) {
				return $this->hon_error('El empleado no se encuentra en el sistema.');
			}

			$d = $this->leerPagoHonorarios(null);
			if (is_string($d)) { return $d; }

			$reparto = $this->repartoHonorarios($empleadoid, $d);
			if (is_string($reparto)) { return $reparto; }

			$factura = $this->subirImagenIngreso('ingreso_factura', 'F', $empleadoid);
			if (!$factura['ok']) { return $factura['alerta']; }
			$comprobante = $this->subirImagenIngreso('ingreso_comprobante', 'C', $empleadoid);
			if (!$comprobante['ok']) { $this->borrarImagenIngreso($factura['nombre'], 0); return $comprobante['alerta']; }

			/* Todas las filas o ninguna: un anticipo a medio guardar descontaría
			   unos meses y otros no. Las imágenes van sólo en la primera cuota,
			   para que editar o borrar otra no se lleve el archivo. */
			$pdo = $this->conectar();
			try {
				$pdo->beginTransaction();
				$ins = $pdo->prepare(
					"INSERT INTO empleado_ingreso
					        (ingreso_formapagoid, ingreso_tipoingresoid, ingreso_empleadoid, ingreso_valor, ingreso_concepto,
					         ingreso_fechafactura, ingreso_fechapago, ingreso_periodo, ingreso_aniomes, ingreso_estado,
					         ingreso_factura, ingreso_comprobante)
					 VALUES (:forma, :tipo, :emp, :valor, :concepto, :ffactura, :fpago, :periodo, :mes, 'C', :factura, :comprobante)");
				$n = count($reparto);
				foreach ($reparto as $i => [$mes, $valor]) {
					$concepto = $n > 1 ? $d['concepto'] . ' · cuota ' . ($i + 1) . ' de ' . $n : $d['concepto'];
					$ins->execute([
						':forma' => $d['forma'], ':tipo' => $d['tipo'], ':emp' => $empleadoid, ':valor' => $valor,
						':concepto' => $this->limpiarCadena($concepto), ':ffactura' => $d['fechafactura'], ':fpago' => $d['fechapago'],
						':periodo' => self::mesTexto($mes), ':mes' => $mes,
						':factura' => $i === 0 ? $factura['nombre'] : '', ':comprobante' => $i === 0 ? $comprobante['nombre'] : '',
					]);
				}
				$pdo->commit();
			} catch (\Throwable $ex) {
				if ($pdo->inTransaction()) { $pdo->rollBack(); }
				$this->borrarImagenIngreso($factura['nombre'], 0);
				$this->borrarImagenIngreso($comprobante['nombre'], 0);
				return $this->hon_error('No se pudo registrar el pago, por favor intente nuevamente.', 'Ocurrió un error inesperado');
			}

			if ($d['tipo'] === 'TIA') {
				$detalle = implode(', ', array_map(fn ($x) => self::mesTexto($x[0]) . ' ' . $this->hon_dinero($x[1]), $reparto));
				$texto = 'Anticipo de ' . $this->hon_dinero($d['valor']) . ' registrado. Se descuenta de los honorarios de: ' . $detalle . '.';
			} else {
				$texto = self::HON_TIPOS[$d['tipo']] . ' de ' . self::mesTexto($d['aniomes']) . ' por ' . $this->hon_dinero($d['valor']) . ' registrado.';
				if ($d['tipo'] === 'TIH' && $this->honAnticipoMes > 0) {
					$texto .= ' Se descontó el anticipo de ' . $this->hon_dinero($this->honAnticipoMes) . ' entregado para ese mes.';
				}
			}
			return json_encode(['tipo' => 'recargar', 'titulo' => 'Pago registrado', 'texto' => $texto, 'icono' => 'success']);
		}

        public function listarPagosIngreso($empleadoid){
			$filas = $this->ejecutarConsulta(
				"SELECT H.*, F.catalogo_descripcion AS FormaPago, T.catalogo_descripcion AS TipoPago,
				        IF(H.ingreso_tipoingresoid = 'TIH',
				           (SELECT SUM(A.ingreso_valor) FROM empleado_ingreso A
				             WHERE A.ingreso_empleadoid = H.ingreso_empleadoid AND A.ingreso_aniomes = H.ingreso_aniomes
				               AND A.ingreso_tipoingresoid = 'TIA' AND A.ingreso_estado <> 'E'), NULL) AS AnticipoMes
				   FROM empleado_ingreso H
				   LEFT JOIN general_tabla_catalogo F ON F.catalogo_valor = H.ingreso_formapagoid
				   LEFT JOIN general_tabla_catalogo T ON T.catalogo_valor = H.ingreso_tipoingresoid
				  WHERE H.ingreso_empleadoid = :empleado AND H.ingreso_estado <> 'E'
				  ORDER BY H.ingreso_aniomes DESC, H.ingreso_id DESC",
				[':empleado' => (int)$empleadoid])->fetchAll();

			$insignia = ['TIH' => 'text-bg-success', 'TIA' => 'text-bg-warning', 'TIP' => 'text-bg-info'];
			$tabla = '';
			foreach ($filas as $r) {
				$id   = (int)$r['ingreso_id'];
				$mes  = (int)$r['ingreso_aniomes'];
				$tipo = (string)$r['ingreso_tipoingresoid'];
				$etiquetaTipo = self::HON_TIPOS[$tipo] ?? html_entity_decode((string)$r['TipoPago'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$fecha = $r['ingreso_fechapago'] ? date('d/m/Y', strtotime($r['ingreso_fechapago'])) : '';

				$adjuntos = '';
				foreach (['ingreso_comprobante' => ['fa-receipt', 'Ver comprobante'], 'ingreso_factura' => ['fa-file-invoice', 'Ver factura']] as $campo => [$icono, $txt]) {
					if (!empty($r[$campo])) {
						$adjuntos .= '<a href="' . $this->hon_h(media_url('ingreso', $r[$campo])) . '" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm" title="' . $txt . '" aria-label="' . $txt . '"><i class="fas ' . $icono . '" aria-hidden="true"></i></a>';
					}
				}

				$tabla .= '
					<tr>
						<td class="ds-ficha__principal" data-order="' . $mes . sprintf('%07d', $id) . '">
							<div class="ds-ficha__nombre">' . ($mes ? self::mesTexto($mes) : $this->hon_h($r['ingreso_periodo'])) . '</div>
							<div class="ds-ficha__meta">' . $this->hon_h($r['ingreso_concepto']) . '</div>'
							. ((float)$r['AnticipoMes'] > 0 ? '<div class="ds-ficha__meta text-warning-emphasis"><i class="fas fa-hand-holding-usd me-1" aria-hidden="true"></i>Se descontó anticipo de ' . $this->hon_dinero($r['AnticipoMes']) . '</div>' : '') . '
						</td>
						<td class="ds-ficha__dato hon-valor" data-etiqueta="Valor" data-order="' . (float)$r['ingreso_valor'] . '">' . $this->hon_dinero($r['ingreso_valor']) . '</td>
						<td class="ds-ficha__dato" data-etiqueta="Forma de pago">' . $this->hon_h($r['FormaPago']) . '</td>
						<td class="ds-ficha__dato" data-etiqueta="Pagado el" data-order="' . $this->hon_h($r['ingreso_fechapago']) . '">' . $fecha . '</td>
						<td class="ds-ficha__estado"><span class="badge ' . ($insignia[$tipo] ?? 'text-bg-secondary') . '">' . $this->hon_h($etiquetaTipo) . '</span></td>
						<td class="ds-ficha__acciones">
							<div class="ds-ficha__botones">
								' . $adjuntos . '
								' . $this->siPuede('editar', 'empleadoList', '<a href="' . APP_URL . 'empleadoIE/' . (int)$empleadoid . '/' . $id . '/" class="btn btn-outline-primary btn-sm" title="Editar" aria-label="Editar el pago de ' . ($mes ? self::mesTexto($mes) : '') . '"><i class="fas fa-pen" aria-hidden="true"></i></a>') . '
								' . $this->siPuede('eliminar', 'empleadoList', '<form class="FormularioAjax" action="' . APP_URL . 'app/ajax/empleadoAjax.php" method="POST" autocomplete="off">
									<input type="hidden" name="modulo_ingreso" value="eliminar">
									<input type="hidden" name="ingreso_id" value="' . $id . '">
									<button type="submit" class="btn btn-outline-danger btn-sm" title="Eliminar" aria-label="Eliminar el pago de ' . ($mes ? self::mesTexto($mes) : '') . '"><i class="fas fa-trash" aria-hidden="true"></i></button>
								</form>') . '
							</div>
						</td>
					</tr>';
			}
			return $tabla;
        }

		public function actualizarIngreso(){
			$ingresoid = (int)($_POST['ingreso_id'] ?? 0);
			$actual = $this->ejecutarConsulta("SELECT * FROM empleado_ingreso WHERE ingreso_id = :id AND ingreso_estado <> 'E'", [':id' => $ingresoid])->fetch();
			if (!$actual) {
				return $this->hon_error('El pago no se encuentra en el sistema.', 'Error');
			}
			$empleadoid = (int)$actual['ingreso_empleadoid'];

			$d = $this->leerPagoHonorarios($actual);
			if (is_string($d)) { return $d; }

			/* Editar es siempre una fila: un anticipo ya repartido se corrige cuota por cuota. */
			$reparto = $this->repartoHonorarios($empleadoid, $d + ['cuotas' => 1], $ingresoid);
			if (is_string($reparto)) { return $reparto; }
			[$mes, $valor] = $reparto[0];

			$campos = [
				'ingreso_formapagoid' => $d['forma'], 'ingreso_tipoingresoid' => $d['tipo'], 'ingreso_valor' => $valor,
				'ingreso_concepto' => $this->limpiarCadena($d['concepto']), 'ingreso_fechafactura' => $d['fechafactura'],
				'ingreso_fechapago' => $d['fechapago'], 'ingreso_periodo' => self::mesTexto($mes), 'ingreso_aniomes' => $mes,
			];

			$nuevas = [];
			foreach (['ingreso_factura' => 'F', 'ingreso_comprobante' => 'C'] as $campo => $prefijo) {
				$sub = $this->subirImagenIngreso($campo, $prefijo, $empleadoid);
				if (!$sub['ok']) {
					foreach ($nuevas as $n) { $this->borrarImagenIngreso($n, $ingresoid); }
					return $sub['alerta'];
				}
				if ($sub['nombre'] !== '') { $campos[$campo] = $sub['nombre']; $nuevas[$campo] = $sub['nombre']; }
			}

			$set = implode(', ', array_map(static fn ($c) => "$c = :$c", array_keys($campos)));
			$param = [':id' => $ingresoid];
			foreach ($campos as $c => $v) { $param[":$c"] = $v; }
			$this->ejecutarConsulta("UPDATE empleado_ingreso SET $set WHERE ingreso_id = :id", $param);

			foreach ($nuevas as $campo => $n) {
				if ((string)$actual[$campo] !== $n) { $this->borrarImagenIngreso((string)$actual[$campo], $ingresoid); }
			}

			return json_encode(['tipo' => 'redireccionar', 'titulo' => 'Pago actualizado',
			                    'texto' => self::mesTexto($mes) . ': ' . (self::HON_TIPOS[$d['tipo']] ?? 'pago') . ' por ' . $this->hon_dinero($valor) . '.',
			                    'icono' => 'success', 'url' => APP_URL . 'empleadoIE/' . $empleadoid . '/']);
        }

        public function eliminarIngreso(){
			$ingresoid = (int)($_POST['ingreso_id'] ?? 0);
			$fila = $this->ejecutarConsulta("SELECT ingreso_aniomes FROM empleado_ingreso WHERE ingreso_id = :id AND ingreso_estado <> 'E'", [':id' => $ingresoid])->fetch();
			if (!$fila) {
				return $this->hon_error('El pago no se encuentra en el sistema.', 'Error');
			}
			$this->ejecutarConsulta("UPDATE empleado_ingreso SET ingreso_estado = 'E' WHERE ingreso_id = :id", [':id' => $ingresoid]);
			return json_encode(['tipo' => 'recargar', 'titulo' => 'Pago eliminado',
			                    'texto' => 'El pago' . ($fila['ingreso_aniomes'] ? ' de ' . self::mesTexto((int)$fila['ingreso_aniomes']) : '') . ' fue eliminado.',
			                    'icono' => 'success']);
		}

        public function BuscarIngreso($ingreso_id){
			return $this->ejecutarConsulta(
				"SELECT H.* FROM empleado_ingreso H WHERE H.ingreso_id = :ingreso AND H.ingreso_estado <> 'E'",
				[':ingreso' => (int)$ingreso_id]);
		}

		/*----------  Módulo egresos  ----------*/
		public function listarTipoEgreso($egreso_tipoid){
			$option="";

			$consulta_datos="SELECT C.catalogo_valor, C.catalogo_descripcion 
								FROM general_tabla_catalogo C
								INNER JOIN general_tabla T on T.tabla_id = C.catalogo_tablaid
								WHERE T.tabla_nombre = 'tipo_egreso'
									AND T.tabla_estado = 'A'
									AND C.catalogo_estado = 'A'";	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){	
                if($egreso_tipoid == $rows['catalogo_valor']){	
					$option.='<option value='.$rows['catalogo_valor'].' selected="selected">'.$rows['catalogo_descripcion'].'</option>';
				}else{		
				$option.='<option value='.$rows['catalogo_valor'].'>'.$rows['catalogo_descripcion'].'</option>';	
                }				
			}
			return $option;
		}

		public function registrarEgreso(){

            # Almacenando datos#
			$egreso_formaegresoid 	= $this->limpiarCadena($_POST['egreso_formaegresoid']);
            $egreso_tipoid 			= $this->limpiarCadena($_POST['egreso_tipoid']);
            $egreso_empleadoid 		= $this->limpiarCadena($_POST['egreso_empleadoid']);
            $egreso_valor     		= $this->limpiarCadena($_POST['egreso_valor']);
			$egreso_pendiente     	= $this->limpiarCadena($_POST['egreso_valor']);
            $egreso_concepto 		= $this->limpiarCadena($_POST['egreso_concepto']);
            $egreso_fechaegreso 	= $this->limpiarCadena($_POST['egreso_fechaegreso']);
            $egreso_fecharegistro	= $this->limpiarCadena($_POST['egreso_fecharegistro']);
            $egreso_periodo 		= $this->limpiarCadena($_POST['egreso_periodo']);
			$egreso_descargado     	= 0;
            $egreso_estado          = "P";
           
            if ($egreso_valor =="") {$egreso_valor = 0;}

			# Verificando campos obligatorios #
		    if($egreso_fechaegreso=="" || $egreso_fecharegistro=="" || $egreso_periodo=="" || $egreso_valor=="" || $egreso_formaegresoid=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);		        
		    }
            $egreso_datos_reg=[
				[
					"campo_nombre"=>"egreso_formaegresoid",
					"campo_marcador"=>":Formaegresoid",
					"campo_valor"=>$egreso_formaegresoid
				],		
                [
					"campo_nombre"=>"egreso_tipoid",
					"campo_marcador"=>":Tipoegresoid",
					"campo_valor"=>$egreso_tipoid
				],			
				[
					"campo_nombre"=>"egreso_empleadoid",
					"campo_marcador"=>":Empleadoid",
					"campo_valor"=>$egreso_empleadoid
				],				
				[
					"campo_nombre"=>"egreso_valor",
					"campo_marcador"=>":Valor",
					"campo_valor"=>$egreso_valor
				],	
				[
					"campo_nombre"=>"egreso_pendiente",
					"campo_marcador"=>":Saldo",
					"campo_valor"=>$egreso_pendiente
				],	
				[
					"campo_nombre"=>"egreso_descargado",
					"campo_marcador"=>":Saldo",
					"campo_valor"=>$egreso_descargado
				],	
				[
					"campo_nombre"=>"egreso_concepto",
					"campo_marcador"=>":Concepto",
					"campo_valor"=>$egreso_concepto
				],
				[
					"campo_nombre"=>"egreso_fechaegreso",
					"campo_marcador"=>":Fecha",
					"campo_valor"=>$egreso_fechaegreso
				],				
				[
					"campo_nombre"=>"egreso_fecharegistro",
					"campo_marcador"=>":Fechapago",
					"campo_valor"=>$egreso_fecharegistro
				],
				[
					"campo_nombre"=>"egreso_periodo",
					"campo_marcador"=>":Periodo",
					"campo_valor"=>$egreso_periodo
				],				
				[
					"campo_nombre"=>"egreso_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>$egreso_estado 
				]
			];	

            $registrar_egreso=$this->guardarDatos("empleado_egreso",$egreso_datos_reg);
            if($registrar_egreso->rowCount()>0){
                $alerta=[
                    "tipo"=>"recargar",
                    "titulo"=>"Egreso registrado",
                    "texto"=>"El egreso se registró correctamente",
                    "icono"=>"success"
                ];

            }
            return json_encode($alerta);
        }

		public function listarOptionDescuento($ingreso_formapagoid){
			$option="";

			$consulta_datos="SELECT * FROM general_tabla_catalogo WHERE catalogo_tablaid = 6 AND catalogo_estado = 'A'";	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){	
                if($ingreso_formapagoid == $rows['catalogo_valor']){	
					$option.='<option value='.$rows['catalogo_valor'].' selected="selected">'.$rows['catalogo_descripcion'].'</option>';
				}else{		
				$option.='<option value='.$rows['catalogo_valor'].'>'.$rows['catalogo_descripcion'].'</option>';	
                }				
			}
			return $option;
		}

		public function listarEgresos($empleadoid){            	
			$tabla="";
			$consulta_datos="SELECT ROW_NUMBER() OVER (ORDER BY egreso_id) AS fila_numero, IFNULL(P.PAGOS_PENDIENTES, 0)PAGOS_PENDIENTES, 
                                F.catalogo_descripcion as FormaEgreso, T.catalogo_descripcion as TipoEgreso, E.* 
                                FROM empleado_egreso E
                                LEFT JOIN (
                                    SELECT COUNT(1)PAGOS_PENDIENTES, trxegreso_egresoid 
                                    FROM empleado_egreso_trx
                                    GROUP BY trxegreso_egresoid
                                )P ON P.trxegreso_egresoid = E.egreso_id
                                LEFT JOIN general_tabla_catalogo F on F.catalogo_valor = egreso_formaegresoid 
                                LEFT JOIN general_tabla_catalogo T on T.catalogo_valor = egreso_tipoid 
                                WHERE (E.egreso_empleadoid = :empleado AND E.egreso_estado NOT IN ('E')) ORDER BY egreso_id DESC";
                $datos = $this->ejecutarConsulta($consulta_datos, [':empleado' => (int)$empleadoid]);
                $datos = $datos->fetchAll();
                foreach($datos as $rows){

                if ($rows['egreso_estado'] == 'C'){
                    $egreso_estado = 'Cancelado';
                    $class = '';
                }elseif($rows['egreso_estado'] == 'P'){
                    $egreso_estado = '<span class="badge bg-danger"> Pendiente';
                    $class = 'class="text-danger"';
                }elseif($rows['egreso_estado'] == 'J'){
                    $egreso_estado = ' Justificado';
                    $class = 'class="text-primary"';
                }

				if($rows['egreso_pendiente'] > 0 ){
					$btnDescargar = '<a href="'.APP_URL.'empleadoDescargaEgreso/'.$rows['egreso_id'].'/" class="btn float-end btn-info btn-sm" style="margin-right: 5px;"><i class="fas fa-download me-1"></i>Descargar</a>';
				}elseif($rows['egreso_pendiente'] == 0 && $rows['PAGOS_PENDIENTES']>0){
					$btnDescargar = '<a href="'.APP_URL.'empleadoDescargaEgreso/'.$rows['egreso_id'].'/" class="btn float-end btn-dark btn-sm" style="margin-right: 5px;"><i class="fas fa-dollar-sign me-1"></i>Pagos</a>';
				}else{				
					$btnDescargar ="";
				}
				
                if($rows['PAGOS_PENDIENTES']>0){
                    $eliminaregreso="disabled";
                }else{
                    $eliminaregreso="";
                }
				
			$tabla.='
				<tr '.$class.'>
					<td>'.$rows['fila_numero'].'</td>
					<td>'.$rows['egreso_periodo'].'</td>
					<td>'.$rows['egreso_valor'].'</td>
					<td>'.$rows['egreso_pendiente'].'</td>
					<td>'.$rows['TipoEgreso'].'</td>
					<td>'.$rows['FormaEgreso'].'</td>                    
					<td>'.$egreso_estado.'</td>
					<td>
						'.$this->siPuede('eliminar','empleadoList','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/empleadoAjax.php" method="POST" autocomplete="off" >
							<input type="hidden" name="modulo_egreso" value="eliminar">
							<input type="hidden" name="egreso_id" value="'.$rows['egreso_id'].'">						
							<button type="submit" class="btn float-end btn-danger btn-sm " style="margin-right: 5px;" '.$eliminaregreso.' title="Eliminar" aria-label="Eliminar"><i class="fas fa-trash"></i></button>
						</form>').'
						'.$this->siPuede('editar','empleadoList','<a href="'.APP_URL.'empleadoEgresoUpdate/'.$empleadoid.'/'.$rows['egreso_id'].'/" class="btn float-end btn-success btn-sm '.$eliminaregreso.'" style="margin-right: 5px;"  title="Editar" aria-label="Editar"><i class="fas fa-pen"></i></a>').'
						'.$btnDescargar.'
					</td>
				</tr>';	
			}
			return $tabla;		
        }

		public function BuscarEgreso($egreso_id){		
			$consulta_datos="SELECT ROW_NUMBER() OVER (ORDER BY egreso_id) AS fila_numero, IFNULL(P.PAGOS_PENDIENTES, 0)PAGOS_PENDIENTES , E.* 
				FROM empleado_egreso E  
				LEFT JOIN (
					SELECT COUNT(1)PAGOS_PENDIENTES, trxegreso_egresoid  
					FROM empleado_egreso_trx
					GROUP BY trxegreso_egresoid 
				)P ON P.trxegreso_egresoid  = E.egreso_id 
				WHERE (E.egreso_id = :egreso AND E.egreso_estado NOT IN ('E')) ORDER BY egreso_id DESC";		


			$datos = $this->ejecutarConsulta($consulta_datos, [':egreso' => (int)$egreso_id]);		
			return $datos;
		}

		public function actualizarEgreso(){
            $egresoid=$this->limpiarCadena($_POST['egreso_id']);

			# Verificando existencia de equipo #
			$egreso=$this->ejecutarConsulta("SELECT * FROM empleado_egreso WHERE egreso_id = :id", [':id' => (int)$egresoid]);
			if($egreso->rowCount()<=0){	
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"El egreso no se encuentra en el sistema",
					"icono"=>"error"
				];
				return json_encode($alerta);		    
			}else{
				$egreso             	= $egreso->fetch();
                $egreso_formaegresoid	= $egreso['egreso_formaegresoid'];
                $egreso_tipoid			= $egreso['egreso_tipoid'];
                $egreso_empleadoid 		= $egreso['egreso_empleadoid'];
                $egreso_valor     		= $egreso['egreso_valor'];
				$egreso_pendiente     	= $egreso['egreso_valor'];
                $egreso_concepto 		= $egreso['egreso_concepto'];
                $egreso_fechaegreso		= $egreso['egreso_fechaegreso'];
                $egreso_fecharegistro	= $egreso['egreso_fecharegistro'];
                $egreso_periodo 		= $egreso['egreso_periodo'];
			}	

            # Almacenando datos#
			$egreso_formaegresoid 	= $this->limpiarCadena($_POST['egreso_formaegresoid']);
            $egreso_tipoid 			= $this->limpiarCadena($_POST['egreso_tipoid']);
            $egreso_empleadoid 		= $this->limpiarCadena($_POST['egreso_empleadoid']);
            $egreso_valor     		= $this->limpiarCadena($_POST['egreso_valor']);
			$egreso_pendiente     	= $this->limpiarCadena($_POST['egreso_valor']);
            $egreso_concepto 		= $this->limpiarCadena($_POST['egreso_concepto']);
            $egreso_fechaegreso   	= $this->limpiarCadena($_POST['egreso_fechaegreso']);
            $egreso_fecharegistro	= $this->limpiarCadena($_POST['egreso_fecharegistro']);
            $egreso_periodo 		= $this->limpiarCadena($_POST['egreso_periodo']);
           
            if ($egreso_valor =="") {$egreso_valor = 0;}

			# Verificando campos obligatorios #
		    if($egreso_fechaegreso=="" || $egreso_fecharegistro=="" || $egreso_periodo=="" || $egreso_valor=="" || $egreso_formaegresoid=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);		        
		    }

            $egreso_datos_reg=[
				[
					"campo_nombre"=>"egreso_formaegresoid",
					"campo_marcador"=>":Formaegresoid",
					"campo_valor"=>$egreso_formaegresoid
				],	
                [
					"campo_nombre"=>"egreso_tipoid",
					"campo_marcador"=>":Tipoid",
					"campo_valor"=>$egreso_tipoid
				],				
				[
					"campo_nombre"=>"egreso_empleadoid",
					"campo_marcador"=>":Empleadoid",
					"campo_valor"=>$egreso_empleadoid
				],				
				[
					"campo_nombre"=>"egreso_valor",
					"campo_marcador"=>":Valor",
					"campo_valor"=>$egreso_valor
				],	
				[
					"campo_nombre"=>"egreso_pendiente",
					"campo_marcador"=>":Saldo",
					"campo_valor"=>$egreso_pendiente
				],	
				[
					"campo_nombre"=>"egreso_concepto",
					"campo_marcador"=>":Concepto",
					"campo_valor"=>$egreso_concepto
				],
				[
					"campo_nombre"=>"egreso_fechaegreso",
					"campo_marcador"=>":Fecha",
					"campo_valor"=>$egreso_fechaegreso
				],				
				[
					"campo_nombre"=>"egreso_fecharegistro",
					"campo_marcador"=>":Fecharegistro",
					"campo_valor"=>$egreso_fecharegistro
				],
				[
					"campo_nombre"=>"egreso_periodo",
					"campo_marcador"=>":Periodo",
					"campo_valor"=>$egreso_periodo
				]
			];	

            $condicion=[
				"condicion_campo"=>"egreso_id",
				"condicion_marcador"=>":egresoid",
				"condicion_valor"=>$egresoid
			];

			if($this->actualizarDatos("empleado_egreso",$egreso_datos_reg,$condicion)){					
				
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Egreso actualizado",
					"texto"=>"El egreso se actualizó correctamente",
					"icono"=>"success"
				];  
            }
            else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Egreso no actualizado",
					"texto"=>"No fue posible actualizar el egreso, por favor intente nuevamente",
					"icono"=>"success"
				];
			}
			return json_encode($alerta);
        }

		public function eliminarEgreso(){			
			$egresoid=$this->limpiarCadena($_POST['egreso_id']);

			$egreso_datos=[
				[
					"campo_nombre"=>"egreso_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=> 'E'
				]
			];

			$condicion=[
				"condicion_campo"=>"egreso_id",
				"condicion_marcador"=>":Egresoid",
				"condicion_valor"=>$egresoid
			];

			if($this->actualizarDatos("empleado_egreso", $egreso_datos, $condicion)){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Egreso actualizado",
					"texto"=>"El egreso fue eliminado correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error inesperado",
					"texto"=>"No hemos podido eliminar el egreso, por favor intente nuevamente",
					"icono"=>"error"
				];
			}

			return json_encode($alerta);
		}

		public function BuscarRubroEgreso($egresoid){
		
			$consulta_datos="SELECT  R.catalogo_descripcion RUBRO, E.* 
					FROM empleado_egreso E
						INNER JOIN general_tabla_catalogo R ON R.catalogo_valor = E.egreso_tipoid 				
					WHERE E.egreso_id = :egreso";	

			$datos = $this->ejecutarConsulta($consulta_datos, [':egreso' => (int)$egresoid]);		
			return $datos;
		}

		public function registrarDescargoEgreso(){

            # Almacenando datos#
			$trxegreso_egresoid 		= $this->limpiarCadena($_POST['trxegreso_egresoid']);
			$descargado					= $this->limpiarCadena($_POST['trxegreso_descargado']);
			$total						= $this->limpiarCadena($_POST['trxegreso_total']);
            $trxegreso_valorcalculado	= $this->limpiarCadena($_POST['trxegreso_pendiente']);
            $trxegreso_descargo			= $this->limpiarCadena($_POST['trxegreso_descargo']);
            $trxegreso_fecha     		= $this->limpiarCadena($_POST['trxegreso_fecha']);
            $trxegreso_fecharegistro	= $this->limpiarCadena($_POST['trxegreso_fecharegistro']);
			$trxegreso_formaegresoid	= $this->limpiarCadena($_POST['trxegreso_formaegresoid']);
			$trxegreso_concepto			= $this->limpiarCadena($_POST['trxegreso_concepto']);
            $trxegreso_periodo 			= $this->limpiarCadena($_POST['trxegreso_periodo']);
            $trxegreso_estado          	= "P";
           
            if ($trxegreso_descargo =="") {$trxegreso_descargo = 0;}
			
			if ($descargado == $total){
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"El egreso ha sido descargado en su totalidad, no existen valores pendientes",
					"icono"=>"error"
				];
				return json_encode($alerta);		 
			}
			// Actualizar saldo del egreso				
			$saldo = $trxegreso_valorcalculado - $trxegreso_descargo;
			$descargado += $trxegreso_descargo;

			if ($saldo == 0){
				$estado_saldo='C';
			}else{
				$estado_saldo = 'P';
			}
			
			# Verificando campos obligatorios #
		    if($trxegreso_fecha=="" || $trxegreso_fecharegistro=="" || $trxegreso_periodo=="" || $trxegreso_descargo=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);		        
		    }
            $trxegreso_datos_reg=[
				[
					"campo_nombre"=>"trxegreso_egresoid",
					"campo_marcador"=>":Egresoid",
					"campo_valor"=>$trxegreso_egresoid
				],		
                [
					"campo_nombre"=>"trxegreso_valorcalculado",
					"campo_marcador"=>":ValorCalculado",
					"campo_valor"=>$trxegreso_valorcalculado
				],			
				[
					"campo_nombre"=>"trxegreso_descargo",
					"campo_marcador"=>":Descargo",
					"campo_valor"=>$trxegreso_descargo
				],				
				[
					"campo_nombre"=>"trxegreso_fecha",
					"campo_marcador"=>":Fecha",
					"campo_valor"=>$trxegreso_fecha
				],	
				[
					"campo_nombre"=>"trxegreso_fecharegistro",
					"campo_marcador"=>":Fecharegistro",
					"campo_valor"=>$trxegreso_fecharegistro
				],	
				[
					"campo_nombre"=>"trxegreso_formaegresoid",
					"campo_marcador"=>":FormaEgreso",
					"campo_valor"=>$trxegreso_formaegresoid
				],
				[
					"campo_nombre"=>"trxegreso_concepto",
					"campo_marcador"=>":Concepto",
					"campo_valor"=>$trxegreso_concepto
				],
				[
					"campo_nombre"=>"trxegreso_periodo",
					"campo_marcador"=>":Periodo",
					"campo_valor"=>$trxegreso_periodo
				],				
				[
					"campo_nombre"=>"trxegreso_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>$trxegreso_estado 
				]
			];	

            $registrar_trxegreso=$this->guardarDatos("empleado_egreso_trx",$trxegreso_datos_reg);
            if($registrar_trxegreso->rowCount()>0){
                $alerta=[
                    "tipo"=>"recargar",
                    "titulo"=>"Descargo de egreso registrado",
                    "texto"=>"El descargo del egreso se registró correctamente",
                    "icono"=>"success"
                ];
				// Actualizar saldo y valor
				$this->ejecutarConsulta("UPDATE empleado_egreso SET egreso_descargado = :descargado, egreso_pendiente = :saldo, egreso_estado = :estado WHERE egreso_id = :egreso", [':descargado' => $descargado, ':saldo' => $saldo, ':estado' => $estado_saldo, ':egreso' => (int)$trxegreso_egresoid]);
            }
            return json_encode($alerta);
        }

		public function listarDescargosPendientes($egresoid){			
			$tabla="";
			$consulta_datos="SELECT ROW_NUMBER() OVER (ORDER BY PT.trxegreso_id) AS fila_numero, PT.*, P.* 
				FROM empleado_egreso_trx PT
				INNER JOIN empleado_egreso P ON P.egreso_id = PT.trxegreso_egresoid  
				WHERE (PT.trxegreso_egresoid = :egreso AND PT.trxegreso_estado NOT IN ('E')) ORDER BY trxegreso_id DESC";		

			$datos = $this->ejecutarConsulta($consulta_datos, [':egreso' => (int)$egresoid]);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
			
			if ($rows['trxegreso_estado'] == 'C'){
				$estado = 'Cancelado';
				$class = '';
			}elseif($rows['trxegreso_estado'] == 'P'){
				$estado = '<span class="badge bg-danger"> Pendiente';
				$class = 'class="text-danger"';
			}elseif($rows['trxegreso_estado'] == 'J'){
				$estado = ' Justificado';
				$class = 'class="text-primary"';
			}
				
			$tabla.='
				<tr '.$class.'>
					<td>'.$rows['fila_numero'].'</td>
					<td>'.$rows['trxegreso_fecha'].'</td>
					<td>'.$rows['trxegreso_periodo'].'</td>
					<td>'.$rows['trxegreso_valorcalculado'].'</td>					
					<td>'.$rows['trxegreso_descargo'].'</td>
					<td>
						'.$this->siPuede('eliminar','empleadoList','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/empleadoAjax.php" method="POST" autocomplete="off" >
							<input type="hidden" name="modulo_egreso" value="eliminardescargo">
							<input type="hidden" name="trxegreso_id" value="'.$rows['trxegreso_id'].'">	
							<input type="hidden" name="trxegreso_egresoid" value="'.$rows['trxegreso_egresoid'].'">	
							<input type="hidden" name="trxegreso_descargo" value="'.$rows['trxegreso_descargo'].'">						
							<button type="submit" class="btn float-end btn-danger btn-sm" style="margin-right: 5px;" title="Eliminar" aria-label="Eliminar"><i class="fas fa-trash"></i></button>
						</form>').'
					</td>
				</tr>';	
			}
			return $tabla;			
		}

		public function eliminarDescargoEgreso(){
			# Almacenando datos#			
			$descargo_id		=$this->limpiarCadena($_POST['trxegreso_id']);
			$egreso_id			=$this->limpiarCadena($_POST['trxegreso_egresoid']);
			$trxegreso_descargo =$this->limpiarCadena($_POST['trxegreso_descargo']);

			$descargo_datos=[
				[
					"campo_nombre"=>"trxegreso_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=> 'E'
				]
			];

			$condicion=[
				"condicion_campo"=>"trxegreso_id",
				"condicion_marcador"=>":Egreso_id",
				"condicion_valor"=>$descargo_id
			];

			// Actualizar saldo y valor
			$actualizar= $this->ejecutarConsulta("UPDATE empleado_egreso 
													SET egreso_descargado = egreso_descargado - :descargoResta, 
														egreso_pendiente = egreso_pendiente + :descargoSuma 
													WHERE egreso_id = :egreso", [':descargoResta' => $trxegreso_descargo, ':descargoSuma' => $trxegreso_descargo, ':egreso' => (int)$egreso_id]);

			if($actualizar->rowCount()<=0){
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error",
					"texto"=>"No fue posible actualizar los valores",
					"icono"=>"error"
				];
				return json_encode($alerta);
			}

			if($this->actualizarDatos("empleado_egreso_trx", $descargo_datos, $condicion)){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Descargo eliminado",
					"texto"=>"El descargo del egreso fue eliminado correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Ocurrió un error inesperado",
					"texto"=>"No hemos podido eliminar el descargo del egreso, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function listarPeriodicidadDescuento($egreso_formaegresoid){
			$option="";

			$consulta_datos="SELECT C.catalogo_valor, C.catalogo_descripcion 
								FROM general_tabla_catalogo C
								INNER JOIN general_tabla T on T.tabla_id = C.catalogo_tablaid
								WHERE T.tabla_nombre = 'periodicidad'
									AND T.tabla_estado = 'A'
									AND C.catalogo_estado = 'A'";	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){	
                if($egreso_formaegresoid == $rows['catalogo_valor']){	
					$option.='<option value='.$rows['catalogo_valor'].' selected="selected">'.$rows['catalogo_descripcion'].'</option>';
				}else{		
				$option.='<option value='.$rows['catalogo_valor'].'>'.$rows['catalogo_descripcion'].'</option>';	
                }				
			}
			return $option;
		}

		public function AnticipoPendiente($empleadoid){
			$tabla="";
			$consulta_datos="SELECT C.catalogo_descripcion tipo_egreso, egreso_fecharegistro fecha, egreso_pendiente pendiente
								FROM empleado_egreso 
								INNER JOIN general_tabla_catalogo C ON C.catalogo_valor = egreso_tipoid
								WHERE egreso_estado = 'P' AND egreso_empleadoid = :empleado";	
			
			$datos = $this->ejecutarConsulta($consulta_datos, [':empleado' => (int)$empleadoid]);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){		
				$tabla.='
					<tr style="font-size: 14px" class="text-danger">
						<td>'.$rows['tipo_egreso'].'</td>
						<td>'.$rows['fecha'].'</td>
						<td>'.$rows['pendiente'].'</td>
						</td>
					</tr>';						
			}
			return $tabla;
		}

		public function ConsolidadoAnticipo($empleadoid){		
			$consulta_datos="SELECT SUM(egreso_valor) VALOR_ANTICIPO, SUM(egreso_pendiente) ANTICIPO_PENDIENTE
						from empleado_egreso 
						where egreso_estado = 'P'
							AND egreso_empleadoid = :empleado";
				
			$datos = $this->ejecutarConsulta($consulta_datos, [':empleado' => (int)$empleadoid]);				
			return $datos;
		}

		/*==============================================================
		| Marcar entrada y salida (vista empleadoEntrada)
		|
		| QUIÉN MARCA
		|
		| El empleado sale SIEMPRE de la sesión: empleado_actual(), el
		| usuario_empleadoid que guarda el login. ANTES la vista buscaba
		| $_SESSION['identificacion'], que nadie guarda, así que nunca
		| encontraba al empleado; y el servidor registraba la marcación
		| para el «empleadoid» y el «estado_es» que llegaran en campos
		| ocultos: bastaba cambiarlos para marcar a nombre de otro.
		|
		| QUÉ SE MARCA
		|
		| Lo decide el servidor: si la última marcación de HOY es una
		| entrada, toca salida; si no, entrada.
		|==============================================================*/

		/** El empleado ACTIVO vinculado al usuario de la sesión, o null. */
		public function empleadoDeLaSesion(): ?array {
			$id = empleado_actual();
			if ($id <= 0) { return null; }
			$fila = $this->ejecutarConsulta("SELECT E.empleado_id, E.empleado_identificacion, E.empleado_nombre, E.empleado_foto,
						E.empleado_fechaingreso, S.sede_nombre, ES.catalogo_descripcion AS especialidad
					FROM sujeto_empleado E
					LEFT JOIN general_sede S ON S.sede_id = E.empleado_sedeid
					LEFT JOIN general_tabla_catalogo ES ON ES.catalogo_valor = E.empleado_especialidadid
					       AND ES.catalogo_tablaid = (SELECT tabla_id FROM general_tabla WHERE tabla_nombre = 'especialidad_empleado' LIMIT 1)
					WHERE E.empleado_id = :id AND E.empleado_estado = 'A'", [':id' => $id])->fetch();
			return $fila ?: null;
		}

		/** Las marcaciones de hoy del empleado, en orden. «Hoy» lo dice PHP
		    (America/Guayaquil), no CURDATE(): MySQL puede estar en otra zona. */
		public function marcacionesDeHoy(int $empleadoId): array {
			return $this->ejecutarConsulta("SELECT asistencia_hora, asistencia_tipo, asistencia_latitud, asistencia_longitud
					FROM empleado_asistencia
					WHERE asistencia_empleadoid = :empleado AND asistencia_hora >= :desde AND asistencia_hora < :hasta
					ORDER BY asistencia_hora, asistencia_id",
				[':empleado' => $empleadoId, ':desde' => date('Y-m-d 00:00:00'), ':hasta' => date('Y-m-d 00:00:00', strtotime('+1 day'))])->fetchAll();
		}

		public function AsistenciaCoordenadas(){
			$aviso = static fn(string $titulo, string $texto, string $icono = 'error') =>
				json_encode(["tipo" => "simple", "titulo" => $titulo, "texto" => $texto, "icono" => $icono]);

			$empleado = $this->empleadoDeLaSesion();
			if ($empleado === null) {
				return $aviso("Sin ficha de empleado", "Su usuario no está vinculado a un empleado activo. Pida a administración que lo vincule.");
			}
			$empleadoid = (int)$empleado['empleado_id'];

			/* Coordenadas: números dentro del rango, y no el 0,0 que deja
			   un formulario enviado sin ubicación. */
			$latitude  = filter_var($_POST['latitude'] ?? '', FILTER_VALIDATE_FLOAT);
			$longitude = filter_var($_POST['longitude'] ?? '', FILTER_VALIDATE_FLOAT);
			if ($latitude === false || $longitude === false || abs($latitude) > 90 || abs($longitude) > 180
				|| (abs($latitude) < 0.0001 && abs($longitude) < 0.0001)) {
				return $aviso("Falta la ubicación", "No se recibió su ubicación. Permita el acceso a la ubicación y vuelva a intentarlo.");
			}

			/* Entrada o salida según la última marcación de hoy. Un doble
			   toque en el botón marcaba dos veces seguidas: se ignora lo que
			   llegue menos de un minuto después de la anterior. */
			$hoy    = $this->marcacionesDeHoy($empleadoid);
			$ultima = $hoy ? end($hoy) : null;
			if ($ultima && time() - strtotime($ultima['asistencia_hora']) < 60) {
				return $aviso("Ya registrado", "Su " . ($ultima['asistencia_tipo'] === 'E' ? "entrada" : "salida")
					. " quedó registrada a las " . date('H:i', strtotime($ultima['asistencia_hora'])) . ".", 'info');
			}
			$estado_es = ($ultima && $ultima['asistencia_tipo'] === 'E') ? 'S' : 'E';

			$fechahora = date('Y-m-d H:i:s');
			$googleMapsLink = "https://www.google.com/maps?q={$latitude},{$longitude}";

			$empleadoasistencia_reg=[
				["campo_nombre"=>"asistencia_empleadoid", "campo_marcador"=>":Empleadoid", "campo_valor"=>$empleadoid],
				["campo_nombre"=>"asistencia_hora",       "campo_marcador"=>":Hora",       "campo_valor"=>$fechahora],
				["campo_nombre"=>"asistencia_tipo",       "campo_marcador"=>":Tipo",       "campo_valor"=>$estado_es],
				["campo_nombre"=>"asistencia_latitud",    "campo_marcador"=>":Latitud",    "campo_valor"=>$latitude],
				["campo_nombre"=>"asistencia_longitud",   "campo_marcador"=>":Longitud",   "campo_valor"=>$longitude],
				["campo_nombre"=>"asistencia_ubicacion",  "campo_marcador"=>":Ubicacion",  "campo_valor"=>$googleMapsLink],
			];

			$registrar_asistenciaempleado=$this->guardarDatos("empleado_asistencia",$empleadoasistencia_reg);

			if($registrar_asistenciaempleado->rowCount()==1){
				return json_encode([
					"tipo"   => "redireccionar",
					"url"    => APP_URL . 'empleadoEntrada/',
					"titulo" => $estado_es === 'E' ? "Entrada registrada" : "Salida registrada",
					"texto"  => ($estado_es === 'E' ? "Entrada" : "Salida") . " a las " . date('H:i', strtotime($fechahora)) . ".",
					"icono"  => "success"
				]);
			}
			return $aviso("Error", "No se pudo registrar su asistencia, por favor intente nuevamente");
		}
	}

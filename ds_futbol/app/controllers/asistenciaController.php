<?php

	namespace app\controllers;
	use app\models\mainModel;
	use \DateTime;
	
	class asistenciaController extends mainModel{		
		public function registrarHoraControlador(){							
			
			# Almacenando datos#
			$hora_inicio 	= $this->limpiarCadena($_POST['hora_inicio']);
			$hora_fin		= $this->limpiarCadena($_POST['hora_fin']);
			$hora_detalle	= $this->limpiarCadena($_POST['detalle']);
			
			# Verificando campos obligatorios #
		    if($hora_inicio=="" || $hora_fin=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);
		    }
			if (($error = $this->validarRangoHora($hora_inicio, $hora_fin)) !== '') {
				return $error;
			}

			$hora_datos_reg=[
				[
					"campo_nombre"=>"hora_inicio",
					"campo_marcador"=>":Horainicio",
					"campo_valor"=>$hora_inicio
				],
				[
					"campo_nombre"=>"hora_fin",
					"campo_marcador"=>":Horafin",
					"campo_valor"=>$hora_fin
				],				
				[
					"campo_nombre"=>"hora_detalle",
					"campo_marcador"=>":Horadetalle",
					"campo_valor"=>$hora_detalle
				],				
				[
					"campo_nombre"=>"hora_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>'A'
				]
			];		

			$registrar_hora=$this->guardarDatos("asistencia_hora",$hora_datos_reg);

			if($registrar_hora->rowCount()>0){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Registro exitoso",
					"texto"=>"La hora se registró correctamente",
					"icono"=>"success"
				];				
			
			}else{				

				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible registrar la hora, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		/*----------  Horas de entrenamiento (vista asistenciaHora)  ----------*/
		/*
		| Una fila por hora: el rango y su duración, el detalle, cuántos
		| horarios la usan y el estado. Marcado de fichas (.ds-crud): tabla en
		| escritorio y ficha por debajo de 992 px.
		|
		| «Horarios» cuenta los horarios no eliminados que la usan: es lo que
		| impide eliminarla (eliminarHoraControlador) y lo que avisa de que
		| cambiarla cambia esos horarios.
		|
		| ANTES: número de fila, horas con segundos, el detalle sin escapar y
		| ordenadas por id, no por la hora.
		*/
		public function listarHoras(){
			$datos = $this->ejecutarConsulta("SELECT H.hora_id, H.hora_inicio, H.hora_fin, H.hora_detalle, H.hora_estado,
						(SELECT COUNT(DISTINCT D.detalle_horarioid)
						   FROM asistencia_horario_detalle D
						   INNER JOIN asistencia_horario AH ON AH.horario_id = D.detalle_horarioid AND AH.horario_estado <> 'E'
						  WHERE D.detalle_horaid = H.hora_id) AS horarios
					FROM asistencia_hora H
					WHERE H.hora_estado <> 'E'
					ORDER BY H.hora_inicio, H.hora_fin, H.hora_detalle")->fetchAll();

			$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');

			$tabla = "";
			foreach ($datos as $rows) {
				$id       = (int)$rows['hora_id'];
				$inicio   = substr((string)$rows['hora_inicio'], 0, 5);
				$fin      = substr((string)$rows['hora_fin'], 0, 5);
				$minutos  = intdiv(strtotime('1970-01-01 ' . $rows['hora_fin'] . ' UTC') - strtotime('1970-01-01 ' . $rows['hora_inicio'] . ' UTC'), 60);
				$duracion = $minutos > 0
					? trim((intdiv($minutos, 60) ? intdiv($minutos, 60) . ' h ' : '') . ($minutos % 60 ? ($minutos % 60) . ' min' : ''))
					: '';
				$usos     = (int)$rows['horarios'];
				$activo   = $rows['hora_estado'] === 'A';
				$detalle  = trim((string)$rows['hora_detalle']);

				$tabla .= '
					<tr>
						<td class="ds-ficha__principal" data-order="' . $h($rows['hora_inicio'] . ' ' . $rows['hora_fin']) . '">
							<div class="ds-ficha__nombre"><i class="far fa-clock me-1 text-body-secondary" aria-hidden="true"></i>' . $inicio . ' – ' . $fin . '</div>
							' . ($duracion !== '' ? '<div class="ds-ficha__meta">' . $duracion . '</div>' : '') . '
						</td>
						<td class="ds-ficha__dato" data-etiqueta="Detalle">' . ($detalle !== '' ? $h($detalle) : '<span class="text-body-secondary">—</span>') . '</td>
						<td class="ds-ficha__dato" data-etiqueta="Horarios" data-order="' . $usos . '">'
							. '<span class="badge rounded-pill ' . ($usos > 0 ? 'text-bg-primary' : 'text-bg-light border') . '" title="Horarios que usan esta hora">' . $usos . '</span></td>
						<td class="ds-ficha__estado" data-order="' . ($activo ? 'Activo' : 'Inactivo') . '"><span class="badge ' . ($activo ? 'text-bg-success' : 'text-bg-secondary') . '">' . ($activo ? 'Activo' : 'Inactivo') . '</span></td>
						<td class="ds-tabla-acciones ds-ficha__acciones"><div class="ds-ficha__botones">
							' . $this->siPuede('editar', 'asistenciaHora', '<a href="' . APP_URL . 'asistenciaHora/' . $id . '/#hora-form" class="btn btn-primary btn-sm ds-ficha__primario" aria-label="Editar la hora ' . $inicio . ' – ' . $fin . '"><i class="fas fa-pen me-1" aria-hidden="true"></i>Editar</a>') . '
							' . $this->siPuede('eliminar', 'asistenciaHora', $usos > 0
								? ds_boton_eliminar('', ['type' => 'button', 'disabled' => true,
									'title' => 'No se puede eliminar: la usa' . ($usos === 1 ? ' 1 horario' : "n $usos horarios")])
								: '<form class="FormularioAjax" action="' . APP_URL . 'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off">
								<input type="hidden" name="modulo_asistencia" value="eliminar">
								<input type="hidden" name="hora_id" value="' . $id . '">
								' . ds_boton_eliminar('la hora ' . $inicio . ' – ' . $fin) . '
							</form>') . '
						</div></td>
					</tr>';
			}
			return $tabla;
		}

		/*
		| Las dos horas, en formato HH:MM (o HH:MM:SS) y la final después de la
		| inicial. Devuelve la alerta en JSON si algo falla, o '' si está bien.
		| Antes se aceptaba cualquier texto y una hora 18:00 – 14:00.
		*/
		private function validarRangoHora(string $inicio, string $fin): string {
			$valida = static fn($t) => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
			if (!$valida($inicio) || !$valida($fin)) {
				$texto = "Las horas deben tener el formato HH:MM, por ejemplo 16:30";
			} elseif (substr($inicio . ':00', 0, 8) >= substr($fin . ':00', 0, 8)) {   /* HH:MM:SS se compara como texto */
				$texto = "La hora fin debe ser posterior a la hora de inicio";
			} else {
				return '';
			}
			return json_encode(["tipo" => "simple", "titulo" => "Revise las horas", "texto" => $texto, "icono" => "error"]);
		}

		public function actualizarHoraControlador(){			
			$horaid=$this->limpiarCadena($_POST['hora_id']);

			# Verificando pago #
			$datos = $this->ejecutarConsulta("SELECT * FROM asistencia_hora WHERE hora_id = :hora", [':hora' => (int)$horaid]);			
			if($datos->rowCount()<=0){
		        $alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No existe la hora en el sistema: ".$horaid,
					"icono"=>"error"
				];
				return json_encode($alerta);
		    }else{
		    	$datos=$datos->fetch();				
		    }				

			# Almacenando datos#
			$hora_inicio 	= $this->limpiarCadena($_POST['hora_inicio']);
			$hora_fin		= $this->limpiarCadena($_POST['hora_fin']);
			$hora_detalle	= $this->limpiarCadena($_POST['detalle']);
			$estado			= $this->limpiarCadena($_POST['estado']);
			
			# Verificando campos obligatorios #
		    if($hora_inicio=="" || $hora_fin=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);
		    }
			if (($error = $this->validarRangoHora($hora_inicio, $hora_fin)) !== '') {
				return $error;
			}
			/* Sólo Activo o Inactivo: «E» es eliminar, y va por su propia acción. */
			if (!in_array($estado, ['A', 'I'], true)) {
				$estado = 'A';
			}
			$hora_datos_reg=[
				[
					"campo_nombre"=>"hora_inicio",
					"campo_marcador"=>":Horainicio",
					"campo_valor"=>$hora_inicio
				],
				[
					"campo_nombre"=>"hora_fin",
					"campo_marcador"=>":Horafin",
					"campo_valor"=>$hora_fin
				],				
				[
					"campo_nombre"=>"hora_detalle",
					"campo_marcador"=>":Horadetalle",
					"campo_valor"=>$hora_detalle
				],				
				[
					"campo_nombre"=>"hora_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>$estado
				]
			];			
		
			$condicion=[
				"condicion_campo"=>"hora_id",
				"condicion_marcador"=>":Horaid",
				"condicion_valor"=>$horaid
			];			

			if($this->actualizarDatos("asistencia_hora",$hora_datos_reg,$condicion)){				
				$alerta=[
					"tipo"=>"redireccionar",			
					"url"=>APP_URL.'asistenciaHora/',					
					"titulo"=>"Hora actualizada",
					"texto"=>"Los datos de la hora ".$horaid." se actualizaron correctamente",
					"icono"=>"success"	
				];								

			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible actualizar los datos de la hora ".$horaid.", por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function BuscarHora($horaid){
		
			$consulta_datos="SELECT H.* 
					FROM asistencia_hora H										
					WHERE hora_id = :hora";	

			$datos = $this->ejecutarConsulta($consulta_datos, [':hora' => (int)$horaid]);		
			return $datos;
		}

		public function eliminarHoraControlador(){
			$horaid=$this->limpiarCadena($_POST['hora_id']);

			/* Una hora que usa algún horario no se elimina: el horario se
			   quedaría sin hora y desaparecería de los listados que la cruzan.
			   La lista ya deshabilita el botón; esto decide de verdad. */
			$usos = (int)$this->ejecutarConsulta("SELECT COUNT(DISTINCT D.detalle_horarioid)
					FROM asistencia_horario_detalle D
					INNER JOIN asistencia_horario AH ON AH.horario_id = D.detalle_horarioid AND AH.horario_estado <> 'E'
					WHERE D.detalle_horaid = :hora", [':hora' => (int)$horaid])->fetchColumn();
			if ($usos > 0) {
				return json_encode([
					"tipo"   => "simple",
					"titulo" => "No se puede eliminar",
					"texto"  => "Esta hora la usa" . ($usos === 1 ? " 1 horario" : "n $usos horarios") . ". Quítela de ellos o inactívela.",
					"icono"  => "warning"
				]);
			}

			$hora_datos=[
				[
					"campo_nombre"=>"hora_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=> 'E'
				]
			];

			$condicion=[
				"condicion_campo"=>"hora_id",
				"condicion_marcador"=>":Horaid",
				"condicion_valor"=>$horaid
			];

			if($this->actualizarDatos("asistencia_hora", $hora_datos, $condicion)){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Hora eliminada",
					"texto"=>"La hora fue eliminada correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible eliminar la hora, por favor intente nuevamente",
					"icono"=>"error"
				];
			}

			return json_encode($alerta);
		}

		//-------------------------------------------------lugar--------------------------------------
		public function BuscarLugar($lugarid){		
			$consulta_datos="SELECT L.* 
					FROM asistencia_lugar L									
					WHERE L.lugar_id = :lugar";	

			$datos = $this->ejecutarConsulta($consulta_datos, [':lugar' => (int)$lugarid]);		
			return $datos;
		}

		public function listarLugar(){			
			$tabla="";		
			$consulta_datos="SELECT ROW_NUMBER() OVER (ORDER BY L.lugar_id) AS fila_numero
					,CASE WHEN L.lugar_estado = 'A' THEN 'Activo' ELSE 'Inactivo' END ESTADO 
					,L.*
					,S.sede_nombre
				FROM asistencia_lugar L  
					INNER JOIN general_sede S ON S.sede_id = L.lugar_sedeid 
				where L.lugar_estado != 'E'
				ORDER BY L.lugar_id ASC";		

			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){			
				$tabla.='
					<tr>
						<td>'.$rows['fila_numero'].'</td>
						<td>'.$rows['sede_nombre'].'</td>
						<td>'.$rows['lugar_nombre'].'</td>
						<td>'.$rows['lugar_direccion'].'</td>
						<td><a href="'.$rows['lugar_detalle'].'" target="_blank">'.$rows['lugar_detalle'].'</a></td>
						<td>'.$rows['ESTADO'].'</td>
						<td>
							'.$this->siPuede('eliminar','asistenciaLugar','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" >
								<input type="hidden" name="modulo_asistencia" value="eliminar_lugar">
								<input type="hidden" name="lugar_id" value="'.$rows['lugar_id'].'">						
								<button type="submit" class="btn float-end btn-danger btn-sm" style="margin-right: 5px;" title="Eliminar" aria-label="Eliminar"><i class="fas fa-trash"></i></button>
							</form>').'							

							<a href="'.APP_URL.'asistenciaLugar/'.$rows['lugar_id'].'/" class="btn float-end btn-success btn-sm" style="margin-right: 5px;"  title="Editar" aria-label="Editar"><i class="fas fa-pen"></i></a>
							
						</td>
					</tr>';	
			}
			return $tabla;			
		}
		public function listarOptionProfesor($lugar_sedeid, $profesorid){			
			$option="";
			$consulta_datos="SELECT empleado_id, empleado_nombre 
								FROM sujeto_empleado
								WHERE empleado_estado = 'A'";
							
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				if($profesorid == $rows["empleado_id"]){
					$option.='<option value='.$rows['empleado_id'].' selected>'.$rows['empleado_nombre'].'</option>';	
				}else{
					$option.='<option value='.$rows['empleado_id'].'>'.$rows['empleado_nombre'].'</option>';	
				}			
			}
			return $option;
		}

		public function listarDetalleHorario($horario_id){			
			$option="";
			$consulta_datos="SELECT  lugar_id, lugar_sedeid, detalle_horaid, empleado_id, detalle_dia	  
							FROM asistencia_horario_detalle
							LEFT JOIN asistencia_lugar ON lugar_id = detalle_lugarid
							LEFT JOIN asistencia_hora ON hora_id = detalle_horaid 
							LEFT JOIN sujeto_empleado ON empleado_id = detalle_profesorid	 
							WHERE detalle_horarioid = :horario
							ORDER BY detalle_dia";
							
			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				$LU = "";
				$MA = "";
				$MI = "";
				$JU = "";
				$VI = "";
				$SA = "";
				$DO = "";		

				switch ($rows["detalle_dia"]) {
					case 1:
						$dia = 'Lunes';
						$LU = "selected";
						break;
					case 2:
						$dia = 'Martes';
						$MA = "selected";
						break;
					case 3:
						$dia = 'Miércoles';
						$MI = "selected";
						break;
					case 4:
						$dia = 'Jueves';
						$JU = "selected";
						break;
					case 5:
						$dia = 'Viernes';
						$VI = "selected";
						break;
					case 6:
						$dia = 'Sábado';
						$SA = "selected";
						break;
					case 7:
						$dia = 'Domingo';
						$DO = "selected";
						break;
					default:
						$dia = 'Día desconocido';
				}

				// Columna 1: Días de la semana
				$column1 = "<select class='form-control' name='dia[]'>
							<option value='1' ".$LU.">Lunes</option>
							<option value='2' ".$MA.">Martes</option>
							<option value='3' ".$MI.">Miércoles</option>
							<option value='4' ".$JU.">Jueves</option>
							<option value='5' ".$VI.">Viernes</option>
							<option value='6' ".$SA.">Sábado</option>
							<option value='7' ".$DO.">Domingo</option>
							</select>";

				// Columna 2: Lugares de entrenamiento con PHP
				$column2 = "<select class='form-control' id='lugar' name='lugar[]'>".$this->listarOptionLugar($rows['lugar_sedeid'], $rows['lugar_id'])."</select>";
				
				// Columna 3: Horarios con PHP
				$column3 = "<select class='form-control' id='hora' name='hora[]'>".$this->listarOptionHora($rows['detalle_horaid'])."</select>";
				
				// Columna 4: Profesores con PHP
				$column4 = "<select class='form-control' id='profesor' name='profesor[]'>".$this->listarOptionProfesor($rows['lugar_sedeid'], $rows['empleado_id'])."</select>";
				
				$option.=		
					"<tr><td>".$column1."</td>
					<td>".$column2."</td>
					<td>".$column3."</td>
					<td>".$column4."</td>                  
					<td><button type='button' class='btn btn-danger btn-sm btn-icon icon-left btn_remove float-end'>Eliminar<i class='entypo-trash'></i></button></td></tr>";	
			}
			return $option;
		}

		public function informacionSede($sedeid){		
			$consulta_datos="SELECT * FROM general_sede WHERE sede_id = :sede";
			$datos = $this->ejecutarConsulta($consulta_datos, [':sede' => (int)$sedeid]);		
			return $datos;
		}

		public function generarHorario($horario_id){			
			$tabla="";
			$consulta_datos = "SELECT  
								'Horario' AS Categoria,
								MAX(CASE WHEN detalle_dia = 1 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Lunes,
								MAX(CASE WHEN detalle_dia = 2 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Martes,
								MAX(CASE WHEN detalle_dia = 3 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Miercoles,
								MAX(CASE WHEN detalle_dia = 4 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Jueves,
								MAX(CASE WHEN detalle_dia = 5 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Viernes							
							FROM asistencia_horario 
							INNER JOIN asistencia_horario_detalle ON detalle_horarioid = horario_id 
							LEFT JOIN asistencia_hora ON hora_id = detalle_horaid 
							WHERE horario_id = :horario
							GROUP BY Categoria
							
							UNION ALL
							
							SELECT 
								'Cancha' AS Categoria,
								MAX(CASE WHEN detalle_dia = 1 THEN lugar_nombre END) AS Lunes,
								MAX(CASE WHEN detalle_dia = 2 THEN lugar_nombre END) AS Martes,
								MAX(CASE WHEN detalle_dia = 3 THEN lugar_nombre END) AS Miercoles,
								MAX(CASE WHEN detalle_dia = 4 THEN lugar_nombre END) AS Jueves,
								MAX(CASE WHEN detalle_dia = 5 THEN lugar_nombre END) AS Viernes								
							FROM asistencia_horario 
							INNER JOIN asistencia_horario_detalle ON detalle_horarioid = horario_id 
							LEFT JOIN asistencia_lugar ON lugar_id = detalle_lugarid
							WHERE horario_id = :horario
							GROUP BY Categoria
							
							UNION ALL
							
							SELECT 
								'Profesor' AS Categoria,
								MAX(CASE WHEN detalle_dia = 1 THEN empleado_nombre END) AS Lunes,
								MAX(CASE WHEN detalle_dia = 2 THEN empleado_nombre END) AS Martes,
								MAX(CASE WHEN detalle_dia = 3 THEN empleado_nombre END) AS Miercoles,
								MAX(CASE WHEN detalle_dia = 4 THEN empleado_nombre END) AS Jueves,
								MAX(CASE WHEN detalle_dia = 5 THEN empleado_nombre END) AS Viernes
							FROM asistencia_horario 
							INNER JOIN asistencia_horario_detalle ON detalle_horarioid = horario_id 
							LEFT JOIN sujeto_empleado ON empleado_id = detalle_profesorid	 
							WHERE horario_id = :horario
							GROUP BY Categoria";
		
							
			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				$tabla.="	<tr style='font-size: 14px'>					
								<th>".$rows['Categoria']."</th>	
								<td>".$rows['Lunes']."</td>
								<td>".$rows['Martes']."</td>
								<td>".$rows['Miercoles']."</td>
								<td>".$rows['Jueves']."</td>
								<td>".$rows['Viernes']."</td>																														
							</tr>";
			}
			return $tabla;
		}

		public function HorarioPDF($horario_id){		
			$consulta_datos = "SELECT  
								'Horario' AS Categoria,
								MAX(CASE WHEN detalle_dia = 1 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Lunes,
								MAX(CASE WHEN detalle_dia = 2 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Martes,
								MAX(CASE WHEN detalle_dia = 3 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Miercoles,
								MAX(CASE WHEN detalle_dia = 4 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Jueves,
								MAX(CASE WHEN detalle_dia = 5 THEN CONCAT(hora_inicio, ' - ', hora_fin) END) AS Viernes							
							FROM asistencia_horario 
							INNER JOIN asistencia_horario_detalle ON detalle_horarioid = horario_id 
							LEFT JOIN asistencia_hora ON hora_id = detalle_horaid 
							WHERE horario_id = :horario";		
							
			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);			
			return $datos;
		}

		public function CanchaPDF($horario_id){
			$consulta_datos = "SELECT 
								'Cancha' AS Categoria,
								MAX(CASE WHEN detalle_dia = 1 THEN lugar_nombre END) AS Lunes,
								MAX(CASE WHEN detalle_dia = 2 THEN lugar_nombre END) AS Martes,
								MAX(CASE WHEN detalle_dia = 3 THEN lugar_nombre END) AS Miercoles,
								MAX(CASE WHEN detalle_dia = 4 THEN lugar_nombre END) AS Jueves,
								MAX(CASE WHEN detalle_dia = 5 THEN lugar_nombre END) AS Viernes								
							FROM asistencia_horario 
							INNER JOIN asistencia_horario_detalle ON detalle_horarioid = horario_id 
							LEFT JOIN asistencia_lugar ON lugar_id = detalle_lugarid
							WHERE horario_id = :horario";		
							
			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);			
			return $datos;
		}

		public function ProfesorPDF($horario_id){			
			$consulta_datos = "SELECT 
								'Profesor' AS Categoria,
								MAX(CASE WHEN detalle_dia = 1 THEN empleado_nombre END) AS Lunes,
								MAX(CASE WHEN detalle_dia = 2 THEN empleado_nombre END) AS Martes,
								MAX(CASE WHEN detalle_dia = 3 THEN empleado_nombre END) AS Miercoles,
								MAX(CASE WHEN detalle_dia = 4 THEN empleado_nombre END) AS Jueves,
								MAX(CASE WHEN detalle_dia = 5 THEN empleado_nombre END) AS Viernes
							FROM asistencia_horario 
							INNER JOIN asistencia_horario_detalle ON detalle_horarioid = horario_id 
							LEFT JOIN sujeto_empleado ON empleado_id = detalle_profesorid	 
							WHERE horario_id = :horario";		
							
			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);	
			return $datos;
		}

		/* $soloActivas: en un formulario de alta (lugares), las activas y la ya
		   elegida; en una búsqueda, todas. */
		public function listarOptionSedebusqueda($sedeid, bool $soloActivas = false){
			$option="";

			$consulta_datos="SELECT sede_id, sede_nombre FROM general_sede WHERE " . sql_sede_activa('sede_id', (int)$sedeid);	
					
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				if($sedeid == $rows['sede_id']){
					$option.='<option value='.$rows['sede_id'].' selected>'.$rows['sede_nombre'].'</option>';
				}else{
					$option.='<option value='.$rows['sede_id'].'>'.$rows['sede_nombre'].'</option>';	
				}
					
			}
			return $option;
		}

		public function listarOptionLugar($sedeid, $lugarid){
			$option="";
			$consulta_datos="SELECT lugar_id, lugar_sedeid, lugar_nombre 
								FROM asistencia_lugar 
								WHERE  lugar_estado = 'A' 
									AND lugar_sedeid = :sede";		

			$datos = $this->ejecutarConsulta($consulta_datos, [':sede' => (int)$sedeid]);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				if($lugarid != 0){
					if($lugarid==$rows['lugar_id']){
						$option.='<option value='.$rows['lugar_id'].' selected="selected">'.$rows['lugar_nombre'].'</option>';
					}else{
						$option.='<option value='.$rows['lugar_id'].'>'.$rows['lugar_nombre'].'</option>';	
					}
				}else{	
					if($sedeid==$rows['lugar_sedeid']){
						$option.='<option value='.$rows['lugar_id'].' selected="selected">'.$rows['lugar_nombre'].'</option>';
					}else{
						$option.='<option value='.$rows['lugar_id'].'>'.$rows['lugar_nombre'].'</option>';	
					}
				}
			}
			return $option;
		}

		public function listarOptionHora($horaid){
			$option="";
			$consulta_datos="SELECT hora_id, CONCAT(hora_detalle, ' | ', hora_inicio, ' - ', hora_fin) AS HORA FROM asistencia_hora WHERE hora_estado = 'A'";						
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){				
				if($horaid==$rows['hora_id']){
					$option.='<option value='.$rows['hora_id'].' selected>'.$rows['HORA'].'</option>';
				}else{
					$option.='<option value='.$rows['hora_id'].'>'.$rows['HORA'].'</option>';	
				}			
			}
			return $option;
		}

		public function registrarLugarControlador(){		

			# Almacenando datos#			
			$lugar_sedeid  	= $this->limpiarCadena($_POST['lugar_sedeid']);
			$lugar_nombre	= $this->limpiarCadena($_POST['lugar_nombre']);
			$lugar_direccion= $this->limpiarCadena($_POST['lugar_direccion']);
			$lugar_detalle	= $this->limpiarCadena($_POST['lugar_detalle']);			
			
			# Verificando campos obligatorios #
		    if($lugar_sedeid=="" || $lugar_nombre=="" || $lugar_direccion==""){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);		        
		    }
			$lugar_datos_reg=[
				[
					"campo_nombre"=>"lugar_sedeid",
					"campo_marcador"=>":Sedeid",
					"campo_valor"=>$lugar_sedeid
				],
				[
					"campo_nombre"=>"lugar_nombre",
					"campo_marcador"=>":Nombre",
					"campo_valor"=>$lugar_nombre
				],				
				[
					"campo_nombre"=>"lugar_direccion",
					"campo_marcador"=>":Direccion",
					"campo_valor"=>$lugar_direccion
				],	
				[
					"campo_nombre"=>"lugar_detalle",
					"campo_marcador"=>":Detalle",
					"campo_valor"=>$lugar_detalle
				],			
				[
					"campo_nombre"=>"lugar_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>"A"
				]
			];		

			$registrar_hora=$this->guardarDatos("asistencia_lugar",$lugar_datos_reg);

			if($registrar_hora->rowCount()>0){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Registro exitoso",
					"texto"=>"Lugar de entrenamiento registrado correctamente",
					"icono"=>"success"
				];				
			
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No se pudo registrar el lugar de entrenamiento, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		/*
		| Sedes del selector de Horarios (2026-11-27): sólo las ACTIVAS y, de
		| ellas, las que la sesión puede ver (sedes_de_la_sesion(), como el
		| resto de listados). Antes salían todas, también las cerradas.
		| Devuelve [sede_id => sede_nombre]. Es también lo que abarca «Todas».
		*/
		public function sedesParaHorarios(): array{
			$permitidas = $this->sedesDeLaSesion();
			if ($permitidas === []) { return []; }
			$filtro = $permitidas === null ? '' : ' AND sede_id IN (' . implode(',', array_map('intval', $permitidas)) . ')';
			$sedes = [];
			foreach ($this->ejecutarConsulta("SELECT sede_id, sede_nombre FROM general_sede
					WHERE " . sql_sede_activa('sede_id') . $filtro . "
					ORDER BY sede_nombre")->fetchAll() as $s) {
				$sedes[(int)$s['sede_id']] = (string)$s['sede_nombre'];
			}
			return $sedes;
		}

		/*
		| Horarios de una sede, o de todas ($horario_sedeid = 0: las de
		| sedesParaHorarios()). Nombre y detalle buscan por un trozo del texto y
		| se suman si se dan los dos (ANTES: «empieza por» y bastaba con uno).
		|
		| Con cada horario: sus días y la hora, el profesor (o profesores: cada
		| día puede darlo uno distinto) y los alumnos activos de su lista.
		| LEFT JOIN al detalle: un horario recién creado y aún sin días se ve
		| (antes no aparecía y no se podía editar desde aquí).
		*/
		public function listarHorarios($horario_nombre, $horario_detalle, $horario_sedeid){
			$sedes = $this->sedesParaHorarios();
			$horario_sedeid = (int)$horario_sedeid;
			/* Una sede que no está en el selector (cerrada o ajena) no se lista. */
			$ids = $horario_sedeid > 0 ? (isset($sedes[$horario_sedeid]) ? [$horario_sedeid] : []) : array_keys($sedes);
			if (!$ids) { return ''; }

			$parametros = [];
			$condiciones = "H.horario_estado <> 'E' AND H.horario_sedeid IN (" . implode(',', $ids) . ")";
			if ($horario_nombre !== '') {
				$condiciones .= " AND H.horario_nombre LIKE :nombre";
				$parametros[':nombre'] = '%' . $horario_nombre . '%';
			}
			if ($horario_detalle !== '') {
				$condiciones .= " AND H.horario_detalle LIKE :detalle";
				$parametros[':detalle'] = '%' . $horario_detalle . '%';
			}

			$datos = $this->ejecutarConsulta("SELECT H.horario_id, H.horario_nombre, H.horario_detalle, H.horario_estado,
						H.horario_sedeid, S.sede_nombre,
						GROUP_CONCAT(DISTINCT D.detalle_dia ORDER BY D.detalle_dia) AS dias,
						MIN(HR.hora_inicio) AS inicio, MAX(HR.hora_fin) AS fin,
						GROUP_CONCAT(DISTINCT E.empleado_nombre ORDER BY E.empleado_nombre SEPARATOR '|') AS profesores,
						IFNULL(T.total, 0) AS ALUMNOS
					FROM asistencia_horario H
					INNER JOIN general_sede S ON S.sede_id = H.horario_sedeid
					LEFT JOIN asistencia_horario_detalle D ON D.detalle_horarioid = H.horario_id
					LEFT JOIN asistencia_hora HR ON HR.hora_id = D.detalle_horaid
					LEFT JOIN sujeto_empleado E ON E.empleado_id = D.detalle_profesorid
					LEFT JOIN (SELECT G.asignahorario_horarioid AS horario, COUNT(DISTINCT G.asignahorario_alumnoid) AS total
							FROM asistencia_asignahorario G
							INNER JOIN sujeto_alumno A ON A.alumno_id = G.asignahorario_alumnoid
							       AND A.alumno_estado = 'A'   /* como «Ver lista»: sólo activos */
							GROUP BY G.asignahorario_horarioid) T ON T.horario = H.horario_id
					WHERE " . $condiciones . "
					GROUP BY H.horario_id, H.horario_nombre, H.horario_detalle, H.horario_estado,
						H.horario_sedeid, S.sede_nombre, T.total
					ORDER BY S.sede_nombre, inicio, H.horario_nombre", $parametros)->fetchAll();

			/*
			| Una fila por horario con el marcado de fichas (.ds-crud, futbol.css):
			| tabla en escritorio y ficha en el teléfono.
			|
			| Las dos acciones de uso diario («Ver lista» y «Asignar alumnos») van
			| con texto; las de mantenimiento (ver, editar, eliminar), en iconos.
			*/
			$h = static fn($v) => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
			$hora = static fn($t) => $t ? substr((string)$t, 0, 5) : '';
			$LETRAS = [1 => ['L', 'Lunes'], 2 => ['M', 'Martes'], 3 => ['X', 'Miércoles'], 4 => ['J', 'Jueves'], 5 => ['V', 'Viernes'], 6 => ['S', 'Sábado'], 7 => ['D', 'Domingo']];
			$hoyIso = (int)date('N');
			$conSede = $horario_sedeid === 0;   /* con «Todas», cada ficha dice su sede */
			$tabla = '';
			foreach($datos as $rows){
				$id       = (int)$rows['horario_id'];
				$nombre   = $h($rows['horario_nombre']);
				$detalle  = trim((string)$rows['horario_detalle']);
				$alumnos  = (int)$rows['ALUMNOS'];
				$activo   = $rows['horario_estado'] == 'A';
				$sedeFila = (int)$rows['horario_sedeid'];

				$dias = array_map('intval', array_filter(explode(',', (string)$rows['dias']), 'strlen'));
				$chips = '';
				foreach ($dias as $d) {
					if (!isset($LETRAS[$d])) { continue; }
					$chips .= '<abbr title="' . $LETRAS[$d][1] . '" class="ds-toma__dia' . ($d === $hoyIso ? ' ds-toma__dia--hoy' : '') . '">' . $LETRAS[$d][0] . '</abbr>';
				}
				$rango = $hora($rows['inicio']) !== '' ? $hora($rows['inicio']) . ' – ' . $hora($rows['fin']) : '';
				$celdaDias = $chips !== ''
					? '<span class="ds-toma__dias">' . $chips . '</span>' . ($rango !== '' ? '<span class="ds-horarios__hora">' . $rango . '</span>' : '')
					: '<span class="text-body-secondary">Sin días</span>';
				/* Uno por línea: cada día puede darlo un profesor distinto, y con
				   comas los nombres largos se partían por la mitad. */
				$nombresProfesor = array_filter(array_map('trim', explode('|', (string)$rows['profesores'])), 'strlen');
				$profesor = $nombresProfesor
					? '<span class="ds-horarios__profesor"><i class="fas fa-chalkboard-user" aria-hidden="true"></i><span>'
						. implode('', array_map(static fn($n) => '<span class="ds-horarios__profe">' . $h($n) . '</span>', $nombresProfesor))
						. '</span></span>'
					: '<span class="text-body-secondary">Sin asignar</span>';
				$rows['profesores'] = implode(', ', $nombresProfesor);   /* para ordenar y filtrar */

				$eliminar = $this->siPuede('eliminar','asistenciaListHorario','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off">
								<input type="hidden" name="modulo_asistencia" value="eliminar_horario">
								<input type="hidden" name="horario_id" value="'.$id.'">
								'.ds_boton_eliminar('el horario '.$rows['horario_nombre']).'
							</form>');

				$tabla.='
					<tr>
						<td class="ds-ficha__principal" data-order="'.$h($rows['sede_nombre'].' '.$rows['inicio'].' '.$rows['horario_nombre']).'">
							<div class="ds-ficha__nombre">'.$nombre.'</div>
							'.($detalle !== '' ? '<div class="ds-ficha__meta">'.$h($detalle).'</div>' : '').'
							'.($conSede ? '<div class="ds-ficha__meta ds-horarios__sedefila"><i class="fas fa-location-dot" aria-hidden="true"></i> '.$h($rows['sede_nombre']).'</div>' : '').'
							<div class="ds-horarios__cuando-meta">'.$celdaDias.'</div>
						</td>
						<td class="ds-ficha__dato ds-horarios__cuando ds-col-opcional" data-etiqueta="Días y hora" data-order="'.$h($rows['inicio']).'">'.$celdaDias.'</td>
						<td class="ds-ficha__dato ds-horarios__prof" data-etiqueta="Profesor" data-order="'.$h($rows['profesores']).'">'.$profesor.'</td>
						<td class="ds-ficha__dato ds-horarios__alumnos" data-order="'.$alumnos.'">
							<i class="fas fa-users" aria-hidden="true"></i><strong>'.$alumnos.'</strong> <span class="ds-horarios__unidad">'.($alumnos === 1 ? 'alumno' : 'alumnos').'</span>
						</td>
						<td class="ds-ficha__estado" data-order="'.($activo ? 'A' : 'I').'"><span class="badge '.($activo ? 'text-bg-success' : 'text-bg-secondary').'">'.($activo ? 'Activo' : 'Inactivo').'</span></td>
						<td class="ds-tabla-acciones ds-ficha__acciones">
							<div class="ds-horarios__acciones">
								<div class="ds-horarios__principales">
									<a href="'.APP_URL.'asistenciaHorarioLista/'.$id.'/" target="_blank" class="btn btn-ver btn-sm" title="Ver lista" aria-label="Ver la lista de '.$nombre.'"><i class="fas fa-list" aria-hidden="true"></i><span class="ds-horarios__txt ms-1">Ver lista</span></a>
									<a href="'.APP_URL.'asistenciaHorarioJugador/'.$id.'/'.$sedeFila.'/" target="_blank" class="btn btn-warning btn-sm" title="Asignar alumnos"><i class="fas fa-link me-1" aria-hidden="true"></i>Asignar<span class="ds-horarios__largo">&nbsp;alumnos</span></a>
								</div>
								<div class="ds-ficha__botones">
									<a href="'.APP_URL.'asistenciaVerHorario/'.$id.'/" target="_blank" class="btn btn-ver btn-sm" title="Ver horario" aria-label="Ver el horario '.$nombre.'"><i class="fas fa-eye" aria-hidden="true"></i></a>
									<a href="'.APP_URL.'asistenciaHorario/'.$id.'/" target="_blank" class="btn btn-actualizar btn-sm" title="Editar" aria-label="Editar el horario '.$nombre.'"><i class="fas fa-pen" aria-hidden="true"></i></a>
									'.$eliminar.'
								</div>
							</div>
						</td>
					</tr>';
			}
			return $tabla;
		}

		/*==============================================================
		| Clases para tomar asistencia (vistas asistencia y asistenciaAlumno)
		|==============================================================
		| Una CLASE es lo que un profesor dicta a una hora: sus franjas de
		| asistencia_horario_detalle con la misma hora de inicio y fin, aunque
		| sean de horarios distintos. Su lista junta a los alumnos de todos
		| esos horarios (2026-11-28, a pedido): el profesor de las 17:00 toma
		| en una sola lista al grupo y a los arqueros que entrenan con él.
		|
		| Sólo cuentan los días y horas de ESE profesor. ANTES se listaba el
		| horario entero en cuanto el profesor dictaba una de sus franjas: el
		| «Personalizado», que dictan dos profesores en días distintos, salía
		| a cada uno con los cuatro días.
		|
		| El día importa: si los arqueros entrenan sólo miércoles y jueves, el
		| lunes la lista de las 17:00 trae sólo al grupo. Un día sin clase en
		| esa franja (o una corrección de administración en otra fecha) muestra
		| a todos los alumnos de la clase.
		|
		| La marca sigue siendo del alumno y del día, y cada una viaja con el
		| horario de su alumno: el servidor la valida como siempre
		| (puedeTomarAsistencia, alumnoEnLista) y la cola sin conexión no cambia.
		|
		| Administración (roles 1 y 2) ve las clases de todos los profesores
		| (y las franjas sin profesor); el resto, las suyas.
		|
		| Sólo horarios activos de sedes activas.
		|
		| URL de la toma: asistenciaAlumno/{profesor}/{franja}/, con la franja
		| como «1700-1800». asistenciaAlumno/{horario}/ sigue sirviendo para un
		| horario completo (dashboard, Hub).
		*/

		/** La franja «1700-1800» de una hora de inicio y fin; «0000-0000» sin hora. */
		public static function franjaDe($inicio, $fin): string {
			$f = static fn($t) => $t ? str_replace(':', '', substr((string)$t, 0, 5)) : '0000';
			return $f($inicio) . '-' . $f($fin);
		}

		/** Varias sesiones del mismo día en una marca, en SQL: la mejor (Presente, Atraso, Justificado, Falta). */
		public static function sqlMarcaCombinada(string $col): string {
			return "COALESCE(ELT(MAX(FIELD($col, 'F', 'J', 'A', 'P')), 'F', 'J', 'A', 'P'), MAX($col))";
		}

		/**
		 * La clase de un horario, «profesor/franja», para abrir su toma desde
		 * asistenciaAlumno/{horario}/ (el enlace del Hub). La de HOY que dicta
		 * la sesión; si no, cualquiera de hoy; si no, la que dicta la sesión;
		 * si no, la primera. null si el horario no tiene franjas activas.
		 */
		public function claseDeHorario(int $horarioId): ?string {
			$filas = $this->ejecutarConsulta("SELECT COALESCE(D.detalle_profesorid, 0) AS profesor, D.detalle_dia AS dia,
						HR.hora_inicio AS inicio, HR.hora_fin AS fin
					FROM asistencia_horario_detalle D
					INNER JOIN asistencia_horario H ON H.horario_id = D.detalle_horarioid AND H.horario_estado = 'A'
					LEFT JOIN asistencia_hora HR ON HR.hora_id = D.detalle_horaid
					WHERE D.detalle_horarioid = :h
					ORDER BY D.detalle_dia, HR.hora_inicio", [':h' => $horarioId])->fetchAll();
			if (!$filas) { return null; }
			$hoy = (int)date('N');
			$emp = (int)empleado_actual();
			$criterios = [
				static fn($r) => (int)$r['dia'] === $hoy && (int)$r['profesor'] === $emp,
				static fn($r) => (int)$r['dia'] === $hoy,
				static fn($r) => (int)$r['profesor'] === $emp,
				static fn($r) => true,
			];
			foreach ($criterios as $c) {
				foreach ($filas as $r) {
					if ($c($r)) { return (int)$r['profesor'] . '/' . self::franjaDe($r['inicio'], $r['fin']); }
				}
			}
			return null;
		}

		/** ¿Ve las clases de todos los profesores? */
		private function veTodasLasClases(): bool {
			return in_array((int)($_SESSION['rol'] ?? 0), [1, 2], true);
		}

		/**
		 * Las franjas de los horarios activos, de un profesor (null: de todos;
		 * 0: las que no tienen profesor), ya agrupadas en clases.
		 *
		 * [clave => ['profesor', 'profesor_nombre', 'inicio', 'fin', 'franja',
		 *            'dias' => [1..7], 'horarios' => [id => ['nombre', 'detalle',
		 *            'sede', 'lugares' => [], 'dias' => []]]]]
		 */
		private function clasesDe(?int $profesor): array {
			$filtro = '';
			$p = [];
			if ($profesor !== null) {
				$filtro = $profesor > 0 ? ' AND D.detalle_profesorid = :p' : ' AND D.detalle_profesorid IS NULL';
				if ($profesor > 0) { $p[':p'] = $profesor; }
			}
			$filas = $this->ejecutarConsulta("SELECT COALESCE(D.detalle_profesorid, 0) AS profesor, E.empleado_nombre AS profesor_nombre,
						HR.hora_inicio AS inicio, HR.hora_fin AS fin, D.detalle_dia AS dia,
						H.horario_id, H.horario_nombre, H.horario_detalle, S.sede_nombre, L.lugar_nombre
					FROM asistencia_horario_detalle D
					INNER JOIN asistencia_horario H ON H.horario_id = D.detalle_horarioid AND H.horario_estado = 'A'
					INNER JOIN general_sede S ON S.sede_id = H.horario_sedeid AND S.sede_estado = 'A'
					LEFT JOIN asistencia_hora HR ON HR.hora_id = D.detalle_horaid
					LEFT JOIN asistencia_lugar L ON L.lugar_id = D.detalle_lugarid
					LEFT JOIN sujeto_empleado E ON E.empleado_id = D.detalle_profesorid
					WHERE 1 = 1" . $filtro . "
					ORDER BY HR.hora_inicio, HR.hora_fin, E.empleado_nombre, H.horario_nombre, D.detalle_dia", $p)->fetchAll();

			$clases = [];
			foreach ($filas as $f) {
				$franja = self::franjaDe($f['inicio'], $f['fin']);
				$clave  = (int)$f['profesor'] . '/' . $franja;
				$c = &$clases[$clave];
				$c ??= ['profesor' => (int)$f['profesor'], 'profesor_nombre' => (string)$f['profesor_nombre'],
				        'inicio' => $f['inicio'] ? substr((string)$f['inicio'], 0, 5) : '', 'fin' => $f['fin'] ? substr((string)$f['fin'], 0, 5) : '',
				        'franja' => $franja, 'dias' => [], 'horarios' => []];
				$id = (int)$f['horario_id'];
				$c['horarios'][$id] ??= ['nombre' => (string)$f['horario_nombre'], 'detalle' => (string)$f['horario_detalle'],
				                         'sede' => (string)$f['sede_nombre'], 'lugares' => [], 'dias' => []];
				$dia = (int)$f['dia'];
				if ($dia >= 1 && $dia <= 7) {
					$c['dias'][$dia] = $dia;
					$c['horarios'][$id]['dias'][$dia] = $dia;
				}
				if ($f['lugar_nombre'] !== null && $f['lugar_nombre'] !== '') { $c['horarios'][$id]['lugares'][(string)$f['lugar_nombre']] = true; }
				unset($c);
			}
			foreach ($clases as &$c) {
				ksort($c['dias']);
				foreach ($c['horarios'] as &$h) { ksort($h['dias']); $h['lugares'] = array_keys($h['lugares']); }
				unset($h);
				/* Los horarios de la clase en orden natural: «Grupo de 4 a 5 años»
				   antes que «Grupo de 10 a 11 años» (alfabético los invertía). Es el
				   orden de los grupos en la toma de asistencia. */
				uasort($c['horarios'], static fn($a, $b) => strnatcasecmp($a['nombre'] . ' ' . $a['detalle'], $b['nombre'] . ' ' . $b['detalle'])
				                                           ?: strnatcasecmp($a['sede'], $b['sede']));
			}
			unset($c);
			return $clases;
		}

		/** Los horarios de la clase que tienen clase ese día de la semana (1 = lunes). */
		private static function horariosDelDia(array $clase, int $dia): array {
			return array_keys(array_filter($clase['horarios'], static fn($h) => isset($h['dias'][$dia])));
		}

		/**
		 * Las clases de la sesión con el estado de la toma de HOY, de lo que
		 * hay que atender primero (en curso, pendiente) a lo último (sin clase).
		 *
		 *   Tomada       todos los alumnos de hoy marcados
		 *   En curso     algunos marcados (X de N)
		 *   Pendiente    hoy hay clase y nadie marcado
		 *   Sin clase    hoy no le toca
		 *   Sin alumnos  la lista está vacía
		 */
		public function clasesParaAsistencia(int $empleado): array {
			$clases = $this->clasesDe($this->veTodasLasClases() ? null : $empleado);
			$this->resumenToma = ['tomada' => 0, 'curso' => 0, 'pendiente' => 0];
			if (!$clases) { return []; }

			$ids = [];
			foreach ($clases as $c) { foreach (array_keys($c['horarios']) as $id) { $ids[$id] = $id; } }
			$en = implode(',', array_map('intval', $ids));   /* enteros: se pueden escribir en la consulta */

			/* Alumnos activos de cada horario. */
			$alumnos = [];
			foreach ($this->ejecutarConsulta("SELECT DISTINCT AH.asignahorario_horarioid AS horario, A.alumno_id AS alumno
					FROM asistencia_asignahorario AH
					INNER JOIN sujeto_alumno A ON A.alumno_id = AH.asignahorario_alumnoid AND A.alumno_estado = 'A'
					WHERE AH.asignahorario_horarioid IN ($en)")->fetchAll() as $r) {
				$alumnos[(int)$r['horario']][(int)$r['alumno']] = true;
			}
			/* En qué sesiones (franjas) tiene marca hoy cada alumno (106): la de
			   las 16:00 no cuenta como tomada la clase de las 17:00. La columna
			   sale de date('d'). */
			$columnaHoy = 'asistencia_D' . date('d');
			$marcadoHoy = [];
			foreach ($this->ejecutarConsulta("SELECT asistencia_alumnoid AS alumno, asistencia_franja AS franja
					FROM asistencia_asistencia
					WHERE asistencia_aniomes = :aniomes AND $columnaHoy IS NOT NULL AND $columnaHoy <> ''",
					[':aniomes' => (int)date('Ym')])->fetchAll() as $r) {
				$marcadoHoy[(int)$r['alumno']][(string)$r['franja']] = true;
			}
			$ultima = [];
			foreach ($this->ejecutarConsulta("SELECT AH.asignahorario_horarioid AS horario, MAX(V.dia_fecha) AS ultima
					FROM asistencia_asignahorario AH
					INNER JOIN sujeto_alumno A ON A.alumno_id = AH.asignahorario_alumnoid AND A.alumno_estado = 'A'
					INNER JOIN insights_v_asistencia_dia V ON V.dia_alumnoid = A.alumno_id
					WHERE AH.asignahorario_horarioid IN ($en)
					GROUP BY AH.asignahorario_horarioid")->fetchAll() as $u) {
				$ultima[(int)$u['horario']] = (string)$u['ultima'];
			}

			$hoy = (int)date('N');
			$lista = [];
			foreach ($clases as $c) {
				$delDia = self::horariosDelDia($c, $hoy);
				$claseHoy = (bool)$delDia;
				$usar = $delDia ?: array_keys($c['horarios']);
				$marcas = [];
				foreach ($usar as $id) { foreach (array_keys($alumnos[$id] ?? []) as $a) { $marcas[$a] = isset($marcadoHoy[$a][$c['franja']]); } }
				$total = count($marcas);
				$hechas = count(array_filter($marcas));

				if ($total === 0) {
					[$clave, $texto, $color, $prioridad] = ['sin-alumnos', 'Sin alumnos', 'text-bg-light', 5];
				} elseif ($hechas >= $total) {
					[$clave, $texto, $color, $prioridad] = ['tomada', 'Tomada hoy', 'text-bg-success', 3];
				} elseif ($hechas > 0) {
					[$clave, $texto, $color, $prioridad] = ['curso', 'En curso', 'text-bg-warning', 1];
				} elseif ($claseHoy) {
					[$clave, $texto, $color, $prioridad] = ['pendiente', 'Pendiente', 'text-bg-danger', 2];
				} else {
					[$clave, $texto, $color, $prioridad] = ['sin-clase', 'Sin clase hoy', 'text-bg-secondary', 4];
				}
				if (isset($this->resumenToma[$clave])) { $this->resumenToma[$clave]++; }

				$ult = '';
				foreach (array_keys($c['horarios']) as $id) { if (($ultima[$id] ?? '') > $ult) { $ult = $ultima[$id]; } }
				foreach ($c['horarios'] as $id => &$h) {
					$h['alumnos'] = count($alumnos[$id] ?? []);
					$h['hoy'] = isset($h['dias'][$hoy]);
				}
				unset($h);

				$lista[] = $c + [
					'hoy_clase' => $claseHoy, 'alumnos' => $total, 'marcados' => $hechas, 'ultima' => $ult,
					'estado' => $clave, 'estado_texto' => $texto, 'estado_color' => $color, 'prioridad' => $prioridad,
					'url' => APP_URL . 'asistenciaAlumno/' . $c['profesor'] . '/' . $c['franja'] . '/',
					'horarios_ids' => array_keys($c['horarios']),
				];
			}
			usort($lista, static fn($a, $b) => [$a['prioridad'], $a['inicio'], $a['profesor_nombre']] <=> [$b['prioridad'], $b['inicio'], $b['profesor_nombre']]);
			return $lista;
		}

		/**
		 * Una clase para tomar su asistencia en una fecha, o null si no existe.
		 *
		 *   clase      la de clasesDe(), con sus horarios y días
		 *   puede      ¿puede la sesión tomarla? (puedeTomarAsistencia en alguno)
		 *   dia_clase  ¿hay clase ese día? Si no, la lista trae a todos
		 *   usados     los horarios cuyos alumnos van en la lista
		 *   alumnos    los de alumnosParaAsistencia, sin repetir, cada uno con su
		 *              'horario', ordenados por horario y apellidos
		 */
		public function claseParaAsistencia(int $profesor, string $franja, string $fecha): ?array {
			if (!preg_match('/^\d{4}-\d{4}$/', $franja)) { return null; }
			$clases = $this->clasesDe($profesor);
			$clase = $clases[$profesor . '/' . $franja] ?? null;
			if (!$clase) { return null; }

			$permitidos = array_values(array_filter(array_keys($clase['horarios']), fn($id) => $this->puedeTomarAsistencia($id)));
			$r = ['clase' => $clase, 'puede' => (bool)$permitidos, 'dia_clase' => false, 'usados' => [], 'alumnos' => []];
			if (!$permitidos) { return $r; }

			$t = strtotime($fecha);
			$delDia = $t !== false ? array_values(array_intersect(self::horariosDelDia($clase, (int)date('N', $t)), $permitidos)) : [];
			$r['dia_clase'] = (bool)$delDia;
			$r['usados'] = $delDia ?: $permitidos;

			$vistos = [];
			foreach ($r['usados'] as $id) {
				foreach ($this->alumnosParaAsistencia($id, $fecha, $franja) as $a) {
					$aid = (int)$a['alumno_id'];
					if (isset($vistos[$aid])) { continue; }   /* en dos horarios de la misma clase: una vez */
					$vistos[$aid] = true;
					$r['alumnos'][] = $a + ['horario' => $id];
				}
			}
			/* Por horario (en el orden de la clase) y, dentro, por apellidos: la
			   toma los muestra en grupos, uno por horario. */
			$orden = array_flip(array_keys($clase['horarios']));
			usort($r['alumnos'], static fn($a, $b) => [$orden[$a['horario']] ?? PHP_INT_MAX, mb_strtolower((string)$a['apellidos']), mb_strtolower((string)$a['nombres'])]
			                                          <=> [$orden[$b['horario']] ?? PHP_INT_MAX, mb_strtolower((string)$b['apellidos']), mb_strtolower((string)$b['nombres'])]);
			return $r;
		}

		/** Cuántas clases están Tomada / En curso / Pendiente hoy, del último clasesParaAsistencia(). */
		public array $resumenToma = ['tomada' => 0, 'curso' => 0, 'pendiente' => 0];

		public function actualizarLugarControlador(){			
			$lugarid =$this->limpiarCadena($_POST['lugar_id']);

			# Verificando pago #
			$datos = $this->ejecutarConsulta("SELECT lugar_id FROM asistencia_lugar WHERE lugar_id = :lugar", [':lugar' => (int)$lugarid]);			
			if($datos->rowCount()<=0){
		        $alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No se encuentra la hora en el sistema: ".$lugarid,
					"icono"=>"error"
				];
				return json_encode($alerta);
		    }else{
		    	$datos=$datos->fetch();				
		    }				

			# Almacenando datos#
			$lugar_sedeid  	= $this->limpiarCadena($_POST['lugar_sedeid']);
			$lugar_nombre	= $this->limpiarCadena($_POST['lugar_nombre']);
			$lugar_direccion= $this->limpiarCadena($_POST['lugar_direccion']);
			$lugar_detalle	= $this->limpiarCadena($_POST['lugar_detalle']);
			$lugar_estado	= $this->limpiarCadena($_POST['estado']);
			
			# Verificando campos obligatorios #
		    if($lugar_sedeid=="" || $lugar_nombre=="" || $lugar_direccion==""){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);		        
		    }			

			$lugar_datos_reg=[
				[
					"campo_nombre"=>"lugar_sedeid",
					"campo_marcador"=>":Sedeid",
					"campo_valor"=>$lugar_sedeid
				],
				[
					"campo_nombre"=>"lugar_nombre",
					"campo_marcador"=>":Nombre",
					"campo_valor"=>$lugar_nombre
				],				
				[
					"campo_nombre"=>"lugar_direccion",
					"campo_marcador"=>":Direccion",
					"campo_valor"=>$lugar_direccion
				],	
				[
					"campo_nombre"=>"lugar_detalle",
					"campo_marcador"=>":Detalle",
					"campo_valor"=>$lugar_detalle
				],			
				[
					"campo_nombre"=>"lugar_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>$lugar_estado
				]
			];			
		
			$condicion=[
				"condicion_campo"=>"lugar_id",
				"condicion_marcador"=>":Lugarid",
				"condicion_valor"=>$lugarid
			];			

			if($this->actualizarDatos("asistencia_lugar",$lugar_datos_reg,$condicion)){				
				$alerta=[
					"tipo"=>"redireccionar",			
					"url"=>APP_URL.'asistenciaLugar/',					
					"titulo"=>"Lugar actualizado",
					"texto"=>"Los datos del lugar ".$lugar_nombre." se actualizaron correctamente",
					"icono"=>"success"	
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible actualizar los datos de la hora ".$lugarid.", por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function eliminarLugarControlador(){			
			$lugarid=$this->limpiarCadena($_POST['lugar_id']);
			$lugar_datos=[
				[
					"campo_nombre"=>"lugar_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=> 'E'
				]
			];
			$condicion=[
				"condicion_campo"=>"lugar_id",
				"condicion_marcador"=>":Lugarid",
				"condicion_valor"=>$lugarid
			];
			if($this->actualizarDatos("asistencia_lugar", $lugar_datos, $condicion)){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Lugar eliminado",
					"texto"=>"El lugar fue eliminado correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible eliminar el lugar, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function registrarHorario(){				
			# Almacenando datos 			
			$lugar_sedeid		= $this->limpiarCadena($_POST['lugar_sedeid']);
			$horario_nombre		= $this->limpiarCadena($_POST['horario_nombre']);
			$horario_detalle	= $this->limpiarCadena($_POST['horario_detalle']);

			# Verificando campos obligatorios #
		    if($lugar_sedeid=="" || $horario_nombre=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);       
		    }		

			$horario_datos_reg=[
				[
					"campo_nombre"=>"horario_sedeid",
					"campo_marcador"=>":Sedeid",
					"campo_valor"=>$lugar_sedeid
				],
				[
					"campo_nombre"=>"horario_nombre",
					"campo_marcador"=>":Nombre",
					"campo_valor"=>$horario_nombre
				],				
				[
					"campo_nombre"=>"horario_detalle",
					"campo_marcador"=>":Detalle",
					"campo_valor"=>$horario_detalle
				],				
				[
					"campo_nombre"=>"horario_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>'A'
				]
			];   	    		

			$registrar_hora=$this->guardarDatos("asistencia_horario",$horario_datos_reg);

			if($registrar_hora->rowCount()>0){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Registro correcto",
					"texto"=>"El horario se registró correctamente",
					"icono"=>"success"
				];	

				$detalle=$this->ejecutarConsulta("SELECT max(horario_id) HORARIO FROM asistencia_horario");// WHERE horario_nombre='$horario_nombre'");
				if($detalle->rowCount()>0){
					$detalle=$detalle->fetch();
					$horario_id=$detalle['HORARIO'];

					$dias = $_POST['dia'];
					$lugares = $_POST['lugar'];
					$horas = $_POST['hora'];
					$profesores = $_POST['profesor'];
			
					for ($i = 0; $i < count($dias); $i++) { 

						$horario_detalle_reg = [
							[
								"campo_nombre" => "detalle_horarioid",
								"campo_marcador" => ":Horarioid",
								"campo_valor" => $horario_id
							],
							[
								"campo_nombre" => "detalle_lugarid",
								"campo_marcador" => ":Lugarid",
								"campo_valor" => $lugares[$i]
							],
							[
								"campo_nombre" => "detalle_horaid",
								"campo_marcador" => ":Horaid",
								"campo_valor" => $horas[$i]
							],
							[
								"campo_nombre" => "detalle_profesorid",
								"campo_marcador" => ":Profesorid",
								"campo_valor" => $profesores[$i]
							],
							[
								"campo_nombre" => "detalle_dia",
								"campo_marcador" => ":Dia",
								"campo_valor" => $dias[$i]
							]
						];				
						$this->guardarDatos("asistencia_horario_detalle",$horario_detalle_reg);
					}	
				}
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible registrar el horario, por favor intente nuevamente",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		}

		public function actualizarHorario(){			
			# Almacenando datos 			
			$lugar_sedeid		= $this->limpiarCadena($_POST['lugar_sedeid']);
			$horario_nombre		= $this->limpiarCadena($_POST['horario_nombre']);
			$horario_detalle	= $this->limpiarCadena($_POST['horario_detalle']);
			$horario_id			= $this->limpiarCadena($_POST['horario_id']);	
			
			# Verificando campos obligatorios #
		    if($lugar_sedeid=="" || $horario_nombre=="" ){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No ha completado todos los campos obligatorios",
					"icono"=>"error"
				];
				return json_encode($alerta);       
		    }		

			$horario_datos_reg=[
				[
					"campo_nombre"=>"horario_sedeid",
					"campo_marcador"=>":Sedeid",
					"campo_valor"=>$lugar_sedeid
				],
				[
					"campo_nombre"=>"horario_nombre",
					"campo_marcador"=>":Nombre",
					"campo_valor"=>$horario_nombre
				],				
				[
					"campo_nombre"=>"horario_detalle",
					"campo_marcador"=>":Detalle",
					"campo_valor"=>$horario_detalle
				],				
				[
					"campo_nombre"=>"horario_estado",
					"campo_marcador"=>":Estado",
					"campo_valor"=>'A'
				]
			];   

			$condicion=[
				"condicion_campo"=>"horario_id",
				"condicion_marcador"=>":Horarioid",
				"condicion_valor"=>$horario_id
			];
			if($this->actualizarDatos("asistencia_horario", $horario_datos_reg, $condicion)){				
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Horario actualizado",
					"texto"=>"El horario se actualizó correctamente",
					"icono"=>"success"
				];

				$detalle=$this->ejecutarConsulta("SELECT detalle_horarioid FROM asistencia_horario_detalle WHERE detalle_horarioid = :horario", [':horario' => (int)$horario_id]);
				if($detalle->rowCount()>0){
					$this->eliminarRegistro("asistencia_horario_detalle","detalle_horarioid",$horario_id);					
				}	

				$dias = $_POST['dia'];
				$lugares = $_POST['lugar'];
				$horas = $_POST['hora'];
				$profesores = $_POST['profesor'];
		
				for ($i = 0; $i < count($dias); $i++) {
					$horario_detalle_reg = [
						[
							"campo_nombre" => "detalle_horarioid",
							"campo_marcador" => ":Horarioid",
							"campo_valor" => $horario_id
						],
						[
							"campo_nombre" => "detalle_lugarid",
							"campo_marcador" => ":Lugarid",
							"campo_valor" => $lugares[$i]
						],
						[
							"campo_nombre" => "detalle_horaid",
							"campo_marcador" => ":Horaid",
							"campo_valor" => $horas[$i]
						],
						[
							"campo_nombre" => "detalle_profesorid",
							"campo_marcador" => ":Profesorid",
							"campo_valor" => $profesores[$i]
						],
						[
							"campo_nombre" => "detalle_dia",
							"campo_marcador" => ":Dia",
							"campo_valor" => $dias[$i]
						]
					];			
					$this->guardarDatos("asistencia_horario_detalle",$horario_detalle_reg);
				}

			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible actualizar los datos del horario: ".$horario_id.", por favor intente nuevamente",
					"icono"=>"success"
				];
			}
			return json_encode($alerta);
		}

		public function eliminarHorario(){
			$horarioid=$this->limpiarCadena($_POST['horario_id']);

			/* Un horario con alumnos asignados no se puede eliminar: la base
			   lo impide con la clave foránea fk_asigna_horario. Se comprueba
			   antes para dar un mensaje claro en lugar de un error SQL.
			   Sin esta comprobación quedaban asignaciones apuntando a un
			   horario inexistente, que es lo que se encontró al declarar las
			   restricciones. */
			/* Sólo bloquean los alumnos ACTIVOS: es lo que cuenta la columna
			   Alumnos y lo que muestra «Ver lista». Antes contaba también los
			   inactivos y un horario que se veía con «0 alumnos» decía «tiene
			   2 alumno(s) asignado(s). Retírelos primero», sin forma de verlos
			   ni retirarlos desde la lista. */
			$asignados = $this->ejecutarConsulta(
				"SELECT SUM(A.alumno_estado = 'A') AS activos, COUNT(1) AS total
				   FROM asistencia_asignahorario G
				   LEFT JOIN sujeto_alumno A ON A.alumno_id = G.asignahorario_alumnoid
				  WHERE G.asignahorario_horarioid = :h", [':h' => $horarioid])->fetch();
			$activos   = (int)($asignados['activos'] ?? 0);
			$inactivos = (int)($asignados['total'] ?? 0) - $activos;

			if($activos > 0){
				return json_encode([
					"tipo"   => "simple",
					"titulo" => "Horario con alumnos",
					"texto"  => "No se puede eliminar: tiene ".$activos." alumno(s) activo(s) asignado(s). Retírelos primero desde «Ver lista».",
					"icono"  => "error"
				]);
			}

			/* Todo de una vez: las asignaciones que quedan (alumnos inactivos,
			   que no se ven en ninguna lista), los detalles y el horario. Los
			   detalles no significan nada sin su horario; la base los borraría
			   en cascada (fk_detalle_horario), pero se eliminan aquí para dejar
			   el flujo explícito. Las asistencias tomadas no apuntan al horario
			   y se conservan. */
			$con = $this->conectar();
			try {
				$con->beginTransaction();
				$con->prepare("DELETE FROM asistencia_asignahorario WHERE asignahorario_horarioid = :h")->execute([':h' => $horarioid]);
				$con->prepare("DELETE FROM asistencia_horario_detalle WHERE detalle_horarioid = :h")->execute([':h' => $horarioid]);
				$eliminahorario = $con->prepare("DELETE FROM asistencia_horario WHERE horario_id = :h");
				$eliminahorario->execute([':h' => $horarioid]);
				$eliminados = $eliminahorario->rowCount();
				$con->commit();
			} catch (\PDOException $e) {
				if ($con->inTransaction()) { $con->rollBack(); }
				$eliminados = 0;
			}

			if($eliminados > 0){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Horario eliminado",
					"texto"=>"El horario fue eliminado correctamente"
						.($inactivos > 0 ? ". También se retiraron ".$inactivos." alumno(s) inactivo(s) que seguían asignados." : ""),
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible eliminar el horario, por favor intente nuevamente",
					"icono"=>"error"
				];
			}

			return json_encode($alerta);
		}

		//-------------------------------------------------Asignar alumnos--------------------------------------
		public function listarAlumnos($horario_id, $sede){	
			// Preparar condiciones dinámicas
			$tabla="";
			$condiciones = [];
			
			$condiciones[] = "A.alumno_estado = 'A' AND A.alumno_sedeid = :sede AND A.alumno_id NOT IN (SELECT asignahorario_alumnoid FROM asistencia_asignahorario)";

			$consulta_datos = "SELECT S.sede_nombre, A.* FROM sujeto_alumno A
							   INNER JOIN general_sede S ON S.sede_id = A.alumno_sedeid
							   WHERE " . implode(" AND ", $condiciones);
			
			// Ejecutar consulta			
			$datos = $this->ejecutarConsulta($consulta_datos, [':sede' => (int)$sede]);
			$datos = $datos->fetchAll();

			/* Como en ListaAlumnosHorario: la fila siempre, el botón según el
			   permiso. Sin «crear», siPuede() vaciaba la fila entera y
			   DataTables avisaba «Requested unknown parameter '0'». */
			$e = static fn ($t) => htmlspecialchars(trim(preg_replace('/\s+/u', ' ', (string)$t)), ENT_QUOTES, 'UTF-8');
			$puedeAsignar = puede('crear', 'asistencia');
			foreach($datos as $rows){
				$operaciones = $puedeAsignar
					? '<form class="FormularioAjax d-inline" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" data-recargar-directo>
							<input type="hidden" name="alumno_id" value="'.(int)$rows['alumno_id'].'">
							<input type="hidden" name="modulo_asistencia" value="asignar_alumno">
							<input type="hidden" name="horario_id" value="'.(int)$horario_id.'">
							<button type="submit" class="btn btn-actualizar btn-sm"><i class="fas fa-plus me-1" aria-hidden="true"></i>Agregar</button>
						</form>'
					: '<span class="text-body-secondary" title="Sin permiso para asignar alumnos al horario">—</span>';
				$tabla.='
					<tr>
						<td>'.$e($rows['sede_nombre']).'</td>
						<td>'.$e($rows['alumno_identificacion']).'</td>
						<td>'.$e($rows['alumno_primernombre'].' '.$rows['alumno_segundonombre'].' '.$rows['alumno_apellidopaterno'].' '.$rows['alumno_apellidomaterno']).'</td>
						<td>'.$e($rows['alumno_fechanacimiento']).'</td>
						<td class="text-end">'.$operaciones.'</td>
					</tr>';
			}
			return $tabla;
		}

		/* Una sola fila por horario, con todas sus franjas: «15:30 - 16:30 /
		   16:00 - 17:00 - Categorías SUB4…». Antes devolvía una fila por franja
		   y un horario con dos (el 18 de Pedro Larrea: cuatro días a una hora
		   y uno a otra) daba dos filas; la vista esperaba una y dejaba el
		   título sin definir («Undefined variable $horario_nombre»). */
		public function buscarHorario($horario_id){
			$consulta_datos="SELECT AH.horario_id,
									CONCAT(GROUP_CONCAT(DISTINCT CONCAT(TIME_FORMAT(H.hora_inicio, '%H:%i'), ' - ', TIME_FORMAT(H.hora_fin, '%H:%i'))
									                    ORDER BY H.hora_inicio SEPARATOR ' / '),
									       ' - ', AH.horario_detalle) AS HORARIO
								FROM asistencia_horario AH
									INNER JOIN asistencia_horario_detalle D ON D.detalle_horarioid = AH.horario_id
									INNER JOIN asistencia_hora H ON H.hora_id = D.detalle_horaid
								WHERE AH.horario_estado = 'A' AND AH.horario_id = :horario
								GROUP BY AH.horario_id, AH.horario_detalle";

			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);		
			return $datos;
		}

		public function BuscarSede($sede_id){
			$consulta_datos="SELECT sede_nombre FROM general_sede WHERE sede_id = :sede";	

			$datos = $this->ejecutarConsulta($consulta_datos, [':sede' => (int)$sede_id]);		
			return $datos;
		}

		/*
		| Agrega un alumno a un horario. Un alumno tiene UN horario.
		|
		| ANTES no comprobaba nada: un doble clic en «Agregar» dejaba la misma
		| fila dos o tres veces (había alumnos con el mismo horario repetido),
		| y una petición hecha a mano podía poner a cualquiera en varios
		| horarios. Ahora: alumno activo, horario activo, sin repetir la fila
		| y sin un segundo horario.
		*/
		public function asignarAlumno(){
			$horario_id = (int)($_POST['horario_id'] ?? 0);
			$alumno_id  = (int)($_POST['alumno_id'] ?? 0);
			$error = static fn (string $t) => json_encode(['tipo' => 'simple', 'titulo' => 'No se agregó', 'texto' => $t, 'icono' => 'error']);

			if ($horario_id <= 0 || $alumno_id <= 0) {
				return $error('No existe información de la asignación de horario al alumno');
			}
			$activo = (int)$this->ejecutarConsulta("SELECT COUNT(*) FROM sujeto_alumno WHERE alumno_id = :a AND alumno_estado = 'A'",
			                                        [':a' => $alumno_id])->fetchColumn();
			if (!$activo) {
				return $error('El alumno no está activo.');
			}
			$hayHorario = (int)$this->ejecutarConsulta("SELECT COUNT(*) FROM asistencia_horario WHERE horario_id = :h AND horario_estado = 'A'",
			                                            [':h' => $horario_id])->fetchColumn();
			if (!$hayHorario) {
				return $error('El horario no existe o está inactivo.');
			}

			$actuales = array_map('intval', $this->ejecutarConsulta(
				"SELECT DISTINCT asignahorario_horarioid FROM asistencia_asignahorario WHERE asignahorario_alumnoid = :a",
				[':a' => $alumno_id])->fetchAll(\PDO::FETCH_COLUMN));

			/* Ya está en este horario (un doble clic): no se repite la fila. */
			if (in_array($horario_id, $actuales, true)) {
				return json_encode(['tipo' => 'recargar_directo']);
			}
			if ($actuales) {
				return $error('Este alumno ya tiene horario. Para cambiarlo, quítelo de su horario actual o cámbielo en su ficha.');
			}

			$asignar = $this->ejecutarConsulta(
				"INSERT INTO asistencia_asignahorario (asignahorario_horarioid, asignahorario_alumnoid) VALUES (:h, :a)",
				[':h' => $horario_id, ':a' => $alumno_id]);
			if ($asignar->rowCount() == 1) {
				return json_encode(['tipo' => 'recargar_directo']);
			}
			return $error('No fue posible agregar el alumno al horario seleccionado');
		}

		public function ListaAlumnosHorario($horarioid){			
			$tabla="";
			$consulta_datos = "SELECT DISTINCT   /* sin las filas repetidas de un doble clic en «Agregar» */
										A.alumno_id, A.alumno_identificacion, A.alumno_imagen,
										A.alumno_primernombre, A.alumno_apellidopaterno,
										A.alumno_apellidomaterno,   /* con DISTINCT, lo del ORDER BY debe estar en el SELECT (error 3065 en producción) */
										CONCAT(A.alumno_primernombre, ' ',A.alumno_segundonombre) AS NOMBRES,
									CONCAT(A.alumno_apellidopaterno, ' ',A.alumno_apellidomaterno) AS APELLIDOS,
										YEAR(A.alumno_fechanacimiento) AS CATEGORIA,
										TIMESTAMPDIFF(YEAR, A.alumno_fechanacimiento, CURDATE()) AS EDAD, H.*
								FROM asistencia_asignahorario H
										INNER JOIN sujeto_alumno A ON A.alumno_id = H.asignahorario_alumnoid
								WHERE H.asignahorario_horarioid = :horario
								  AND A.alumno_estado = 'A'   /* los inactivos no entrenan: fuera de la lista */
								ORDER BY A.alumno_apellidopaterno, A.alumno_apellidomaterno";

			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horarioid]);
			$datos = $datos->fetchAll();
			/*
			| La fila se dibuja siempre; sólo el botón depende del permiso.
			|
			| Antes siPuede('eliminar') envolvía la fila ENTERA (los datos y el
			| botón): a un rol sin permiso de eliminar en Asistencia —Secretaria—
			| le llegaban filas vacías, <tr></tr>, y DataTables avisaba
			| «Requested unknown parameter '0' for row 0, column 0». Además el
			| <form> iba entre <tr> y <td>, que no es HTML válido: ahora vive
			| dentro de la celda de operaciones.
			*/
			/*
			| Presentación (2026-11-27): ficha como Alumnos y el Reporte de
			| asistencia —foto o iniciales, nombre, cédula, categoría y edad—,
			| tabla en escritorio y fichas en el teléfono (.ds-crud, futbol.css).
			| Columnas: Alumno, Categoría, Acciones.
			*/
			$e = static fn ($t) => htmlspecialchars(trim(preg_replace('/\s+/u', ' ', html_entity_decode((string)$t, ENT_QUOTES, 'UTF-8'))), ENT_QUOTES, 'UTF-8');
			$puedeEliminar = puede('eliminar', 'asistencia');
			foreach($datos as $rows){
				$nombre  = trim(preg_replace('/\s+/u', ' ', $rows['NOMBRES'].' '.$rows['APELLIDOS']));
				$orden   = trim(preg_replace('/\s+/u', ' ', $rows['APELLIDOS'].' '.$rows['NOMBRES']));
				$inicial = mb_strtoupper(mb_substr(html_entity_decode((string)$rows['alumno_primernombre']), 0, 1) . mb_substr(html_entity_decode((string)$rows['alumno_apellidopaterno']), 0, 1));
				$edad    = $rows['EDAD'] !== null ? (int)$rows['EDAD'] : null;

				$botones = '<a href="'.APP_URL.'alumnoProfile/'.(int)$rows['alumno_id'].'/" class="btn btn-primary btn-sm ds-ficha__primario" title="Ver ficha" aria-label="Ver la ficha de '.$e($nombre).'"><i class="fas fa-id-card me-1" aria-hidden="true"></i><span class="ds-ficha__texto">Ver ficha</span></a>';
				if ($puedeEliminar) {
					$botones .= '<form class="FormularioAjax d-inline" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off">
							<input type="hidden" name="asignahorario_alumnoid" value="'.(int)$rows['asignahorario_alumnoid'].'">
							<input type="hidden" name="modulo_asistencia" value="eliminar_alumnolista">
							<button type="submit" class="btn btn-outline-danger btn-sm" title="Quitar del horario" aria-label="Quitar a '.$e($nombre).' del horario"><i class="fas fa-user-minus" aria-hidden="true"></i></button>
						</form>';
				}

				$tabla.='
					<tr>
						<td class="ds-ficha__principal" data-order="'.$e($orden).'">
							<div class="ds-ficha__con-imagen">
								'.$this->avatarAlumno($rows['alumno_imagen'], $inicial).'
								<div class="min-w-0">
									<div class="ds-ficha__nombre">'.$e($nombre).'</div>
									<div class="ds-ficha__meta"><i class="fas fa-id-card" aria-hidden="true"></i> '.$e($rows['alumno_identificacion']).'</div>
								</div>
							</div>
						</td>
						<td class="ds-ficha__dato" data-etiqueta="Categoría" data-order="'.(int)$rows['CATEGORIA'].'">'
							.$e($rows['CATEGORIA']).($edad !== null ? ' <span class="text-body-secondary">· '.$edad.' '.($edad === 1 ? 'año' : 'años').'</span>' : '').'</td>
						<td class="ds-tabla-acciones ds-ficha__acciones"><div class="ds-ficha__botones">'.$botones.'</div></td>
					</tr>';
			}
			return $tabla;			
		}

		
		/*
		public function ListadoAlumnos($horarioid, $fecha){			
			$tabla="";
			
			$dateTime = new DateTime($fecha);
			$fecha_formateada = $dateTime->format("d-m-Y");

			$anio 		= date('Y', strtotime($fecha)); // Obtiene el año
			$mes 		= date('m', strtotime($fecha));  // Obtiene el mes
			$dia 		= date('d', strtotime($fecha)); // Obtiene el día		
			
			$consulta_datos = "SELECT 
									A.alumno_id, A.alumno_identificacion, 
									CONCAT(A.alumno_primernombre, ' ',A.alumno_segundonombre) AS NOMBRES,  
									CONCAT(A.alumno_apellidopaterno, ' ',A.alumno_apellidomaterno) AS APELLIDOS,
									YEAR(A.alumno_fechanacimiento) AS CATEGORIA, H.*,
									CASE 
										WHEN $dia = 1 THEN E.asistencia_D01
										WHEN $dia = 2 THEN E.asistencia_D02
										WHEN $dia = 3 THEN E.asistencia_D03
										WHEN $dia = 4 THEN E.asistencia_D04
										WHEN $dia = 5 THEN E.asistencia_D05
										WHEN $dia = 6 THEN E.asistencia_D06
										WHEN $dia = 7 THEN E.asistencia_D07
										WHEN $dia = 8 THEN E.asistencia_D08
										WHEN $dia = 9 THEN E.asistencia_D09
										WHEN $dia = 10 THEN E.asistencia_D10
										WHEN $dia = 11 THEN E.asistencia_D11
										WHEN $dia = 12 THEN E.asistencia_D12
										WHEN $dia = 13 THEN E.asistencia_D13
										WHEN $dia = 14 THEN E.asistencia_D14
										WHEN $dia = 15 THEN E.asistencia_D15
										WHEN $dia = 16 THEN E.asistencia_D16
										WHEN $dia = 17 THEN E.asistencia_D17
										WHEN $dia = 18 THEN E.asistencia_D18
										WHEN $dia = 19 THEN E.asistencia_D19
										WHEN $dia = 20 THEN E.asistencia_D20
										WHEN $dia = 21 THEN E.asistencia_D21
										WHEN $dia = 22 THEN E.asistencia_D22
										WHEN $dia = 23 THEN E.asistencia_D23
										WHEN $dia = 24 THEN E.asistencia_D24
										WHEN $dia = 25 THEN E.asistencia_D25
										WHEN $dia = 26 THEN E.asistencia_D26
										WHEN $dia = 27 THEN E.asistencia_D27
										WHEN $dia = 28 THEN E.asistencia_D28
										WHEN $dia = 29 THEN E.asistencia_D29
										WHEN $dia = 30 THEN E.asistencia_D30
										WHEN $dia = 31 THEN E.asistencia_D31
									END AS asistencia_dia

								FROM asistencia_asignahorario H
									INNER JOIN sujeto_alumno A ON A.alumno_id = H.asignahorario_alumnoid	
									LEFT JOIN (
										SELECT * 
										FROM asistencia_asistencia 
										WHERE asistencia_aniomes = $anio$mes
									) E ON E.asistencia_alumnoid = H.asignahorario_alumnoid								
								WHERE H.asignahorario_horarioid = $horarioid AND A.alumno_estado = 'A'
								ORDER BY asistencia_dia, APELLIDOS";
			
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				$btn_j = $btn_f = $btn_a = $btn_p = 'btn-dark';
			switch ($rows['asistencia_dia']) {
				case 'J':
					$btn_j = 'btn-info';
					break;
				case 'F':
					$btn_f = 'btn-info';
					break;
				case 'A':
					$btn_a = 'btn-info';
					break;
				case 'P':
					$btn_p = 'btn-info';
					break;
				default:
					$btn_j = $btn_f = $btn_a = $btn_p = 'btn-dark';
					$rows['asistencia_dia'] = 'NR';
					break;
			}	
				
				$tabla.='					
					<tr>
						'.$this->siPuede('crear','asistencia','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" data-recargar-directo>
						<td>'.$rows['CATEGORIA'].'</td>
						<td><input type="hidden" name="asignahorario_alumnoid" value="'.$rows['asignahorario_alumnoid'].'">'.$rows['APELLIDOS'].' '.$rows['NOMBRES'].'</td>
											
						<td style="width: 220px;">
							<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" data-recargar-directo>
								<input type="hidden" name="modulo_asistencia" value="asistencia">
								<input type="hidden" name="estado" value="J">
								<input type="hidden" name="fecha" value="'.$fecha_formateada.'">
								<input type="hidden" name="alumno_id" value="'.$rows['alumno_id'].'">						
								<button type="submit" class="btn float-end '.$btn_j.' btn-sm" style="margin-right: 5px;">Justificado</button>
							</form>').'
							'.$this->siPuede('crear','asistencia','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" data-recargar-directo>
								<input type="hidden" name="modulo_asistencia" value="asistencia">
								<input type="hidden" name="estado" value="F">
								<input type="hidden" name="fecha" value="'.$fecha_formateada.'">
								<input type="hidden" name="alumno_id" value="'.$rows['alumno_id'].'">						
								<button type="submit" class="btn float-end '.$btn_f.' btn-sm" style="margin-right: 5px;">Falta</button>
							</form>').'
							'.$this->siPuede('crear','asistencia','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" data-recargar-directo>
								<input type="hidden" name="modulo_asistencia" value="asistencia">	
								<input type="hidden" name="estado" value="A">
								<input type="hidden" name="fecha" value="'.$fecha_formateada.'">
								<input type="hidden" name="alumno_id" value="'.$rows['alumno_id'].'">						
								<button type="submit" class="btn float-end '.$btn_a.' btn-sm" style="margin-right: 5px;">Atraso</button>
							</form>').'
							'.$this->siPuede('crear','asistencia','<form class="FormularioAjax" action="'.APP_URL.'app/ajax/asistenciaAjax.php" method="POST" autocomplete="off" data-recargar-directo>
								<input type="hidden" name="modulo_asistencia" value="asistencia">	
								<input type="hidden" name="estado" value="P">
								<input type="hidden" name="fecha" value="'.$fecha_formateada.'">
								<input type="hidden" name="alumno_id" value="'.$rows['alumno_id'].'">						
								<button type="submit" class="btn float-end '.$btn_p.' btn-sm" style="margin-right: 5px;">Presente</button>
							</form>').'
						</td>						
					</tr>
					';
			}
			return $tabla;			
		}
		*/

		public function ListadoAlumnos($horarioid, $fecha){			
			$tabla="";
			
			$dateTime = new DateTime($fecha);
			$fecha_formateada = $dateTime->format("d-m-Y");

			$anio 		= date('Y', strtotime($fecha)); // Obtiene el año
			$mes 		= date('m', strtotime($fecha));  // Obtiene el mes
			$dia 		= date('d', strtotime($fecha)); // Obtiene el día		
			
			$consulta_datos = "SELECT 
									A.alumno_id, A.alumno_identificacion, 
									CONCAT(A.alumno_primernombre, ' ',A.alumno_segundonombre) AS NOMBRES,  
									CONCAT(A.alumno_apellidopaterno, ' ',A.alumno_apellidomaterno) AS APELLIDOS,
									YEAR(A.alumno_fechanacimiento) AS CATEGORIA, H.*,
									CASE 
										WHEN $dia = 1 THEN E.asistencia_D01
										WHEN $dia = 2 THEN E.asistencia_D02
										WHEN $dia = 3 THEN E.asistencia_D03
										WHEN $dia = 4 THEN E.asistencia_D04
										WHEN $dia = 5 THEN E.asistencia_D05
										WHEN $dia = 6 THEN E.asistencia_D06
										WHEN $dia = 7 THEN E.asistencia_D07
										WHEN $dia = 8 THEN E.asistencia_D08
										WHEN $dia = 9 THEN E.asistencia_D09
										WHEN $dia = 10 THEN E.asistencia_D10
										WHEN $dia = 11 THEN E.asistencia_D11
										WHEN $dia = 12 THEN E.asistencia_D12
										WHEN $dia = 13 THEN E.asistencia_D13
										WHEN $dia = 14 THEN E.asistencia_D14
										WHEN $dia = 15 THEN E.asistencia_D15
										WHEN $dia = 16 THEN E.asistencia_D16
										WHEN $dia = 17 THEN E.asistencia_D17
										WHEN $dia = 18 THEN E.asistencia_D18
										WHEN $dia = 19 THEN E.asistencia_D19
										WHEN $dia = 20 THEN E.asistencia_D20
										WHEN $dia = 21 THEN E.asistencia_D21
										WHEN $dia = 22 THEN E.asistencia_D22
										WHEN $dia = 23 THEN E.asistencia_D23
										WHEN $dia = 24 THEN E.asistencia_D24
										WHEN $dia = 25 THEN E.asistencia_D25
										WHEN $dia = 26 THEN E.asistencia_D26
										WHEN $dia = 27 THEN E.asistencia_D27
										WHEN $dia = 28 THEN E.asistencia_D28
										WHEN $dia = 29 THEN E.asistencia_D29
										WHEN $dia = 30 THEN E.asistencia_D30
										WHEN $dia = 31 THEN E.asistencia_D31
									END AS asistencia_dia

								FROM asistencia_asignahorario H
									INNER JOIN sujeto_alumno A ON A.alumno_id = H.asignahorario_alumnoid	
									LEFT JOIN (
										SELECT * 
										FROM asistencia_asistencia 
										WHERE asistencia_aniomes = $anio$mes
									) E ON E.asistencia_alumnoid = H.asignahorario_alumnoid								
								WHERE H.asignahorario_horarioid = $horarioid AND A.alumno_estado = 'A'
								ORDER BY APELLIDOS";
			
			$datos = $this->ejecutarConsulta($consulta_datos);
			$datos = $datos->fetchAll();
			foreach($datos as $rows){
				$btn_j = $btn_f = $btn_a = $btn_p = 'btn-dark';
				switch ($rows['asistencia_dia']) {
					case 'J':
						$btn_j = 'btn-info';
						break;
					case 'F':
						$btn_f = 'btn-info';
						break;
					case 'A':
						$btn_a = 'btn-info';
						break;
					case 'P':
						$btn_p = 'btn-info';
						break;
					default:
						$btn_j = $btn_f = $btn_a = $btn_p = 'btn-dark';
						$rows['asistencia_dia'] = 'NR';
						break;
				}	
				
				$tabla .= '					
							<tr>
								<td>'.$rows['CATEGORIA'].'</td>
								<td>'.$rows['APELLIDOS'].' '.$rows['NOMBRES'].'</td>
								<td style="width: 1px; white-space: nowrap;">
					<div class="btn-group btn-group-sm" role="group" aria-label="Estado de asistencia">
									<button type="button" class="btn '.$btn_p.' btn-asistencia" aria-pressed="'.($btn_p === 'btn-info' ? 'true' : 'false').'" data-estado="P" data-alumnoid="'.$rows['alumno_id'].'" data-fecha="'.$fecha_formateada.'">Presente</button>
									<button type="button" class="btn '.$btn_a.' btn-asistencia" aria-pressed="'.($btn_a === 'btn-info' ? 'true' : 'false').'" data-estado="A" data-alumnoid="'.$rows['alumno_id'].'" data-fecha="'.$fecha_formateada.'">Atraso</button>
									<button type="button" class="btn '.$btn_f.' btn-asistencia" aria-pressed="'.($btn_f === 'btn-info' ? 'true' : 'false').'" data-estado="F" data-alumnoid="'.$rows['alumno_id'].'" data-fecha="'.$fecha_formateada.'">Falta</button>
									<button type="button" class="btn '.$btn_j.' btn-asistencia" aria-pressed="'.($btn_j === 'btn-info' ? 'true' : 'false').'" data-estado="J" data-alumnoid="'.$rows['alumno_id'].'" data-fecha="'.$fecha_formateada.'">Justificado</button>								
								</div>								
								</td>
							</tr>';

			}
			return $tabla;			
		}

		public function BuscarHorarioSede($horario_id){
			$consulta_datos="SELECT S.sede_nombre, H.* 
								FROM asistencia_horario H
        							INNER JOIN general_sede S ON S.sede_id = H.horario_sedeid
							WHERE H.horario_estado = 'A' AND H.horario_id = :horario";	

			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horario_id]);		
			return $datos;
		}

		public function listaHorarioPDF($horarioid){		
			$consulta_datos=("SELECT A.alumno_identificacion AS CEDULA, 
									CONCAT(A.alumno_primernombre, ' ',A.alumno_segundonombre) AS NOMBRES,  
									CONCAT(A.alumno_apellidopaterno, ' ',A.alumno_apellidomaterno) AS APELLIDOS,
									case when alumno_numcamiseta = 0 then null else alumno_numcamiseta end AS NUMCAMISETA,
									YEAR(A.alumno_fechanacimiento) AS CATEGORIA, H.*
								FROM asistencia_asignahorario H
										INNER JOIN sujeto_alumno A ON A.alumno_id = H.asignahorario_alumnoid
								WHERE H.asignahorario_horarioid = :horario
								  AND A.alumno_estado = 'A'   /* igual que la lista en pantalla */
								ORDER BY A.alumno_apellidopaterno");
			$datos = $this->ejecutarConsulta($consulta_datos, [':horario' => (int)$horarioid]);
			return $datos;
		}

		public function eliminar_alumnolista(){	
			# Almacenando datos
			$alumnoid = $_POST['asignahorario_alumnoid'];
					
			# Verificando campos obligatorios #
			if($alumnoid == ""){
		    	$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No existe información del alumno",
					"icono"=>"error"
				];
				return json_encode($alerta);       
		    }				
			
			$eliminar_jugador = $this->eliminarRegistro("asistencia_asignahorario","asignahorario_alumnoid",$alumnoid);
			
			if($eliminar_jugador->rowCount()>0){
				$alerta=[
					"tipo"=>"recargar",
					"titulo"=>"Alumno eliminado de la lista",
					"texto"=> "Lista actualizada correctamente",
					"icono"=>"success"
				];
			}else{
				$alerta=[
					"tipo"=>"simple",
					"titulo"=>"Error",
					"texto"=>"No fue posible eliminar el alumno de la lista",
					"icono"=>"error"
				];
			}
			return json_encode($alerta);
		} 

		/*==============================================================
		| Tomar asistencia de un horario (vista asistenciaAlumno)
		|
		| La pantalla marca cada alumno con fetch, sin recargar, y lee la
		| respuesta: { ok: true, estado } o { ok: false, texto }. ANTES la
		| respuesta era «recargar_directo», la pantalla no la leía y pintaba
		| el botón como guardado aunque la sesión hubiese caducado o se
		| cortara la señal: la marca se perdía sin que nadie lo supiera.
		|
		| Y el servidor aceptaba cualquier estado, fecha y alumno: un profesor
		| podía reescribir días pasados o marcar a alumnos que no son suyos.
		| Ahora (puedeTomarAsistencia):
		|   · estado P, A, F o J;
		|   · el alumno, activo y asignado a ESE horario;
		|   · el horario, suyo (lo dicta), de una de sus sedes o, para
		|     administración (roles 1 y 2), cualquiera;
		|   · la fecha, hoy, salvo administración, que puede corregir otros días
		|     (no futuros).
		|==============================================================*/

		/**
		 * Los alumnos activos del horario con su marca del día en ESA sesión
		 * (franja), '' si no la tienen. Desde la 106 la marca es por sesión:
		 * la de otra hora del mismo día no cuenta aquí.
		 */
		public function alumnosParaAsistencia(int $horarioId, string $fecha, string $franja): array {
			$t = strtotime($fecha);
			if ($t === false) { return []; }
			$columna = 'asistencia_D' . date('d', $t);      /* un entero de date(), no del usuario */
			return $this->ejecutarConsulta("SELECT A.alumno_id,
						TRIM(CONCAT_WS(' ', A.alumno_apellidopaterno, A.alumno_apellidomaterno)) AS apellidos,
						TRIM(CONCAT_WS(' ', A.alumno_primernombre, A.alumno_segundonombre)) AS nombres,
						YEAR(A.alumno_fechanacimiento) AS categoria,
						COALESCE(E.marca, '') AS marca
					FROM (SELECT DISTINCT asignahorario_alumnoid FROM asistencia_asignahorario WHERE asignahorario_horarioid = :horario) H
					INNER JOIN sujeto_alumno A ON A.alumno_id = H.asignahorario_alumnoid AND A.alumno_estado = 'A'
					LEFT JOIN (SELECT asistencia_alumnoid, MAX(NULLIF($columna, '')) AS marca FROM asistencia_asistencia
					            WHERE asistencia_aniomes = :aniomes AND asistencia_franja = :franja GROUP BY asistencia_alumnoid) E ON E.asistencia_alumnoid = A.alumno_id
					ORDER BY apellidos, nombres", [':horario' => $horarioId, ':aniomes' => (int)date('Ym', $t), ':franja' => $franja])->fetchAll();
		}

		/*
		| Al día o en mora, para la toma de asistencia.
		|
		| El MISMO criterio que la lista de pagos (pagosController::
		| listarAlumnosPagos): lo que debe = saldo pendiente + pensiones
		| cumplidas desde su último pago de pensión × su pensión (la de la
		| sede, o la de su descuento activo: beca 100 % DBC, beca 50 % DBP o
		| descuento DDS). Así el profesor y quien cobra ven lo mismo.
		|
		| «beca»: tiene beca completa (DBC) y no debe nada. No paga pensión,
		| así que «sin pagos» o «al día» dirían algo que no es.
		|
		| Quien nunca pagó una pensión las debe desde su ingreso
		| (mainModel::baseSinPagos), como en Pagos y Cobranza.
		|
		| «sinpagos»: nunca pagó una pensión y aún no debe ninguna (por
		| ejemplo, ingresa el mes que viene). Decir «al día» de quien nunca
		| pagó confundiría al profesor.
		|
		| Devuelve [alumno_id => ['estado' => mora|beca|aldia|sinpagos,
		|                         'meses' => pensiones, 'deuda' => importe]].
		*/
		public function estadoPagosAlumnos(array $ids): array {
			$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
			if (!$ids) { return []; }
			$en = implode(',', $ids);   /* enteros: se pueden escribir en la consulta */

			$filas = $this->ejecutarConsulta("SELECT A.alumno_id, A.alumno_fechaingreso, S.sede_pension, D.descuento_valor, D.descuento_rubroid,
						UP.ultima, COALESCE(PP.saldo, 0) AS saldo
					FROM sujeto_alumno A
					LEFT JOIN general_sede S ON S.sede_id = A.alumno_sedeid
					LEFT JOIN alumno_pago_descuento D ON D.descuento_alumnoid = A.alumno_id
					       AND D.descuento_estado = 'S' AND D.descuento_rubroid IN ('DBC', 'DBP', 'DDS')   /* beca 100 %, beca 50 % o descuento: el valor es la pensión que paga (como pagosNew) */
					LEFT JOIN (SELECT pago_alumnoid, " . self::sqlUltimoMesPagado() . " AS ultima   /* fecha o periodo del pago, el mayor (mainModel) */
					             FROM alumno_pago WHERE pago_rubroid = 'RPE' AND pago_estado <> 'E' AND pago_alumnoid IN ($en)
					            GROUP BY pago_alumnoid) UP ON UP.pago_alumnoid = A.alumno_id
					LEFT JOIN (SELECT pago_alumnoid, SUM(pago_saldo) AS saldo
					             FROM alumno_pago WHERE pago_estado = 'P' AND pago_alumnoid IN ($en)
					            GROUP BY pago_alumnoid) PP ON PP.pago_alumnoid = A.alumno_id
					WHERE A.alumno_id IN ($en)")->fetchAll();

			$estado = [];
			foreach ($filas as $f) {
				$pension = $f['descuento_valor'] !== null ? (float)$f['descuento_valor'] : (float)$f['sede_pension'];
				$sinPago = !$f['ultima'] || str_starts_with((string)$f['ultima'], '0000');
				/* Nunca pagó una pensión: desde su ingreso (mainModel::baseSinPagos). */
				$meses   = $pension > 0 && $f['descuento_rubroid'] !== 'DBC'
				         ? $this->mesesPensionAdeudados($sinPago ? $this->baseSinPagos($f['alumno_fechaingreso']) : $f['ultima']) : 0;
				$saldo   = (float)$f['saldo'];
				$deuda   = round($saldo + $meses * $pension, 2);
				$estado[(int)$f['alumno_id']] = [
					'estado' => match (true) {
						$deuda > 0                         => 'mora',
						$f['descuento_rubroid'] === 'DBC'  => 'beca',
						$sinPago && $pension > 0           => 'sinpagos',
						default                            => 'aldia',
					},
					'meses'  => $meses,
					'deuda'  => $deuda,
				];
			}
			return $estado;
		}

		/** Cabecera de la pantalla: nombre, sede, días y hora del horario activo, o null. */
		public function resumenHorario(int $horarioId): ?array {
			$fila = $this->ejecutarConsulta("SELECT H.horario_id, H.horario_nombre, H.horario_detalle, H.horario_sedeid, S.sede_nombre,
						GROUP_CONCAT(DISTINCT D.detalle_dia ORDER BY D.detalle_dia) AS dias,
						MIN(HR.hora_inicio) AS inicio, MAX(HR.hora_fin) AS fin,
						GROUP_CONCAT(DISTINCT L.lugar_nombre ORDER BY L.lugar_nombre SEPARATOR ', ') AS lugares,
						GROUP_CONCAT(DISTINCT E.empleado_nombre ORDER BY E.empleado_nombre SEPARATOR '|') AS profesores
					FROM asistencia_horario H
					LEFT JOIN general_sede S ON S.sede_id = H.horario_sedeid
					LEFT JOIN asistencia_horario_detalle D ON D.detalle_horarioid = H.horario_id
					LEFT JOIN asistencia_hora HR ON HR.hora_id = D.detalle_horaid
					LEFT JOIN asistencia_lugar L ON L.lugar_id = D.detalle_lugarid
					LEFT JOIN sujeto_empleado E ON E.empleado_id = D.detalle_profesorid
					WHERE H.horario_id = :horario AND H.horario_estado = 'A'
					GROUP BY H.horario_id, H.horario_nombre, H.horario_detalle, H.horario_sedeid, S.sede_nombre", [':horario' => $horarioId])->fetch();
			return $fila ?: null;
		}

		/**
		 * ¿Puede la sesión tomar asistencia en este horario? Quien lo dicta o
		 * quien tiene su sede (con «todas las sedes», cualquiera). Es alcance
		 * por sede (sedes_de_la_sesion); qué DÍAS se marcan es otra cosa y va
		 * por rol: puedeMarcarOtrosDias().
		 */
		public function puedeTomarAsistencia(int $horarioId): bool {
			if ($this->sedesDeLaSesion() === null) { return true; }
			$fila = $this->ejecutarConsulta("SELECT H.horario_sedeid,
						SUM(D.detalle_profesorid = :empleado) AS dicta
					FROM asistencia_horario H
					LEFT JOIN asistencia_horario_detalle D ON D.detalle_horarioid = H.horario_id
					WHERE H.horario_id = :horario AND H.horario_estado = 'A'
					GROUP BY H.horario_sedeid", [':horario' => $horarioId, ':empleado' => empleado_actual()])->fetch();
			if (!$fila) { return false; }
			return (int)$fila['dicta'] > 0 || in_array((int)$fila['horario_sedeid'], $this->sedesDeLaSesion(), true);
		}

		/**
		 * ¿Puede marcar un día que no sea hoy? Administración (roles 1 y 2),
		 * el mismo criterio que el selector de fecha de asistenciaAlumno-view.
		 * Va por rol y no por sedes: dar «todas las sedes» a un profesor le
		 * amplía los horarios, no le permite corregir otros días.
		 */
		public function puedeMarcarOtrosDias(): bool {
			return in_array(rol_actual(), [1, 2], true);
		}

		/** La fecha pedida, como Y-m-d, si la sesión puede marcarla; si no, ''. */
		private function fechaDeMarca(string $fecha): string {
			$fecha = trim($fecha);
			$d = \DateTime::createFromFormat('!Y-m-d', $fecha) ?: \DateTime::createFromFormat('!d-m-Y', $fecha);
			if (!$d) { return ''; }
			$f = $d->format('Y-m-d');
			if ($f > date('Y-m-d')) { return ''; }                            /* nunca días futuros */
			if (!$this->puedeMarcarOtrosDias() && $f !== date('Y-m-d')) { return ''; }   /* profesor: sólo hoy */
			return $f;
		}

		/**
		 * Lista de una clase (profesor + franja, ver claseParaAsistencia) para
		 * una fecha, en JSON: el cambio de fecha de administración sin recargar.
		 * Cada alumno lleva su horario. La toma de un horario sin franja ya no
		 * existe (asistenciaAlumno/{horario}/ lleva a su clase).
		 */
		public function listaAsistenciaJson(): string {
			$fecha  = $this->fechaDeMarca((string)($_POST['fecha'] ?? ''));
			$franja = (string)($_POST['franja'] ?? '');
			if ($franja === '') {
				return json_encode(['ok' => false, 'texto' => 'Esta página es de una versión anterior: vuelva a Registrar asistencia y abra la clase.'], JSON_UNESCAPED_UNICODE);
			}
			if ($fecha === '') { return json_encode(['ok' => false, 'texto' => 'Esa fecha no se puede registrar.'], JSON_UNESCAPED_UNICODE); }
			$c = $this->claseParaAsistencia((int)($_POST['profesor'] ?? 0), $franja, $fecha);
			if (!$c || !$c['puede']) {
				return json_encode(['ok' => false, 'texto' => 'No puede tomar asistencia en esta clase.'], JSON_UNESCAPED_UNICODE);
			}
			$h = static fn($v) => html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			return json_encode(['ok' => true, 'fecha' => $fecha, 'dia_clase' => $c['dia_clase'], 'usados' => $c['usados'],
				'alumnos' => array_map(static fn($a) => [
					'id' => (int)$a['alumno_id'], 'apellidos' => $h($a['apellidos']), 'nombres' => $h($a['nombres']),
					'categoria' => (string)$a['categoria'], 'marca' => (string)$a['marca'], 'horario' => (int)$a['horario'],
				], $c['alumnos'])], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		}

		/**
		 * La franja de una marca, comprobada (2026-11-28, migración 106).
		 *
		 * Con franja: tiene que ser una de las del horario; si no, null (la
		 * marca se rechaza). Sin franja —una página o una cola del celular de
		 * antes de este cambio—: la única franja que tiene el horario ese día
		 * de la semana; si tiene varias o ninguna, '' (marca del día, como
		 * antes).
		 */
		private function franjaDeMarca(int $horario, string $franja, string $fecha): ?string {
			static $cache = [];
			if (!isset($cache[$horario])) {
				$cache[$horario] = [];
				foreach ($this->ejecutarConsulta("SELECT D.detalle_dia AS dia, HR.hora_inicio AS inicio, HR.hora_fin AS fin
						FROM asistencia_horario_detalle D
						LEFT JOIN asistencia_hora HR ON HR.hora_id = D.detalle_horaid
						WHERE D.detalle_horarioid = :h", [':h' => $horario])->fetchAll() as $r) {
					$cache[$horario][self::franjaDe($r['inicio'], $r['fin'])][(int)$r['dia']] = true;
				}
			}
			$franjas = $cache[$horario];
			if ($franja !== '') {
				return preg_match('/^\d{4}-\d{4}$/', $franja) && isset($franjas[$franja]) ? $franja : null;
			}
			$t = strtotime($fecha);
			$dia = $t !== false ? (int)date('N', $t) : 0;
			$delDia = array_keys(array_filter($franjas, static fn($dias) => isset($dias[$dia])));
			return count($delDia) === 1 ? (string)$delDia[0] : '';
		}

		public function registro_asistencia(){
			$error = static fn(string $texto) => json_encode(["ok" => false, "tipo" => "simple", "titulo" => "No se guardó",
				"texto" => $texto, "icono" => "error"], JSON_UNESCAPED_UNICODE);

			$estado    = strtoupper(trim((string)($_POST['estado'] ?? '')));
			$alumno_id = (int)($_POST['alumno_id'] ?? 0);
			$horario   = (int)($_POST['horario_id'] ?? 0);
			$fecha     = $this->fechaDeMarca((string)($_POST['fecha'] ?? ''));

			if (!in_array($estado, ['P', 'A', 'F', 'J'], true)) { return $error("Estado de asistencia no válido."); }
			if ($fecha === '')                                  { return $error("Esa fecha no se puede registrar."); }
			if ($horario <= 0 || !$this->puedeTomarAsistencia($horario)) {
				return $error("No puede tomar asistencia en este horario.");
			}
			if (!$this->alumnoEnLista($horario, $alumno_id)) { return $error("El alumno no está en la lista de este horario."); }
			$franja = $this->franjaDeMarca($horario, (string)($_POST['franja'] ?? ''), $fecha);
			if ($franja === null) { return $error("Esa hora no es de este horario."); }

			if (!$this->guardarMarca($alumno_id, $fecha, $franja, $estado)) { return $error("No se pudo guardar la asistencia, intente de nuevo."); }

			return json_encode(["ok" => true, "icono" => "success", "estado" => $estado, "alumno_id" => $alumno_id, "fecha" => $fecha,
				"texto" => "Asistencia guardada"], JSON_UNESCAPED_UNICODE);
		}

		/** ¿El alumno está ACTIVO y en la lista del horario? */
		private function alumnoEnLista(int $horario, int $alumno): bool {
			return (int)$this->ejecutarConsulta("SELECT COUNT(*) FROM asistencia_asignahorario H
					INNER JOIN sujeto_alumno A ON A.alumno_id = H.asignahorario_alumnoid AND A.alumno_estado = 'A'
					WHERE H.asignahorario_horarioid = :horario AND H.asignahorario_alumnoid = :alumno",
				[':horario' => $horario, ':alumno' => $alumno])->fetchColumn() > 0;
		}

		/** La marca que hoy tiene el alumno ese día en esa sesión (franja), o ''. */
		private function marcaActual(int $alumno, string $fecha, string $franja): string {
			$t = strtotime($fecha);
			$columna = 'asistencia_D' . date('d', $t);      /* un entero de date(), no del usuario */
			return (string)$this->ejecutarConsulta("SELECT COALESCE(MAX(NULLIF($columna, '')), '') FROM asistencia_asistencia
					WHERE asistencia_alumnoid = :alumno AND asistencia_aniomes = :aniomes AND asistencia_franja = :franja",
				[':alumno' => $alumno, ':aniomes' => (int)date('Ym', $t), ':franja' => $franja])->fetchColumn();
		}

		/**
		 * Escribe la marca de un alumno en un día y una sesión: la fila del
		 * mes y la franja en asistencia_asistencia (la crea si no existe; clave
		 * única uq_asistencia_sesion, migración 106) y su columna Dnn.
		 */
		private function guardarMarca(int $alumno, string $fecha, string $franja, string $estado): bool {
			$t   = strtotime($fecha);
			$dia = 'asistencia_D' . date('d', $t);      /* un entero de date(), no del usuario */
			try {
				/* Un UPDATE que no cambia nada (la misma marca otra vez) también es un éxito. */
				$this->ejecutarConsulta("INSERT INTO asistencia_asistencia (asistencia_alumnoid, asistencia_aniomes, asistencia_franja, $dia)
						VALUES (:alumno, :aniomes, :franja, :estado)
						ON DUPLICATE KEY UPDATE $dia = VALUES($dia)",
					[':alumno' => $alumno, ':aniomes' => (int)date('Ym', $t), ':franja' => $franja, ':estado' => $estado]);
				return true;
			} catch (\Throwable $e) {
				return false;
			}
		}

		/*==============================================================
		| Asistencia SIN CONEXIÓN (PWA de toma de asistencia)
		|
		| El profesor marca en la cancha sin señal: las marcas quedan en
		| el celular (IndexedDB, asistencia-offline.js) y llegan aquí en
		| lote cuando vuelve la conexión, quizá al día siguiente.
		|
		| PLAZO: el profesor puede enviar marcas de hasta DIAS_SIN_CONEXION
		| días atrás (decisión de la escuela, 2026-11-18); administración,
		| cualquier día pasado, como ya podía. Nunca días futuros.
		|
		| CONFLICTOS: cada marca trae «anterior», lo que el celular creía
		| que había en el servidor al marcar. Sólo se escribe si el servidor
		| sigue así (o vacío, o ya con la misma marca). Si mientras tanto
		| alguien registró otra cosa —oficina u otro profesor—, se CONSERVA
		| la del servidor y se devuelve «conflicto» con su valor, para que
		| el profesor lo vea. Así una marca vieja del celular no pisa una
		| corrección hecha después.
		|==============================================================*/
		const DIAS_SIN_CONEXION = 3;
		const MARCAS_POR_LOTE   = 200;

		/** La fecha de una marca tomada sin conexión, si se acepta; si no, ''. */
		private function fechaDeMarcaSinConexion(string $fecha): string {
			$d = \DateTime::createFromFormat('!Y-m-d', trim($fecha));
			if (!$d || $d->format('Y-m-d') !== trim($fecha)) { return ''; }
			$f = $d->format('Y-m-d');
			if ($f > date('Y-m-d')) { return ''; }
			if ($this->puedeMarcarOtrosDias()) { return $f; }
			return $f >= date('Y-m-d', strtotime('-' . self::DIAS_SIN_CONEXION . ' days')) ? $f : '';
		}

		/**
		 * Recibe un lote de marcas tomadas sin conexión. Cada una:
		 * {clave, horario, franja, alumno, fecha, estado, anterior}. Devuelve
		 * por marca {clave, resultado: ok|conflicto|rechazada, actual?, texto?}.
		 * Una marca mala no detiene al resto. La franja es la sesión (106); una
		 * cola de antes del cambio llega sin ella: ver franjaDeMarca.
		 */
		public function registrarMarcasLote(array $marcas): array {
			$NOMBRE = ['P' => 'Presente', 'A' => 'Atraso', 'F' => 'Falta', 'J' => 'Justificado'];
			$puede  = [];   /* horario => bool, para no repetir la consulta */
			$res    = [];

			foreach (array_slice($marcas, 0, self::MARCAS_POR_LOTE) as $m) {
				if (!is_array($m)) { continue; }
				$clave    = substr((string)($m['clave'] ?? ''), 0, 120);
				$horario  = (int)($m['horario'] ?? 0);
				$alumno   = (int)($m['alumno'] ?? 0);
				$estado   = strtoupper(trim((string)($m['estado'] ?? '')));
				$anterior = strtoupper(trim((string)($m['anterior'] ?? '')));
				$fecha    = $this->fechaDeMarcaSinConexion((string)($m['fecha'] ?? ''));
				$rechazo  = static fn(string $t) => ['clave' => $clave, 'resultado' => 'rechazada', 'texto' => $t];

				if (!isset($NOMBRE[$estado])) { $res[] = $rechazo('Estado de asistencia no válido.'); continue; }
				if ($fecha === '') {
					$res[] = $rechazo('Fuera de plazo: las marcas sin conexión se aceptan hasta ' . self::DIAS_SIN_CONEXION . ' días después. Pida a administración que la registre.');
					continue;
				}
				if ($horario <= 0 || !($puede[$horario] ??= $this->puedeTomarAsistencia($horario))) {
					$res[] = $rechazo('No puede tomar asistencia en este horario.'); continue;
				}
				if (!$this->alumnoEnLista($horario, $alumno)) { $res[] = $rechazo('El alumno ya no está en la lista de este horario.'); continue; }
				$franja = $this->franjaDeMarca($horario, (string)($m['franja'] ?? ''), $fecha);
				if ($franja === null) { $res[] = $rechazo('Esa hora ya no es de este horario.'); continue; }

				$actual = $this->marcaActual($alumno, $fecha, $franja);
				if ($actual !== '' && $actual !== $anterior && $actual !== $estado) {
					$res[] = ['clave' => $clave, 'resultado' => 'conflicto', 'actual' => $actual,
						'texto' => 'Ya estaba registrado como ' . ($NOMBRE[$actual] ?? $actual) . '; se conservó.'];
					continue;
				}
				$res[] = $this->guardarMarca($alumno, $fecha, $franja, $estado)
					? ['clave' => $clave, 'resultado' => 'ok', 'estado' => $estado]
					: ['clave' => $clave, 'resultado' => 'error', 'texto' => 'No se pudo guardar; se reintentará.'];
			}
			return $res;
		}

		/** Endpoint del lote: JSON con {ok, resultados}. */
		public function registrarMarcasLoteJson(): string {
			$marcas = json_decode((string)($_POST['marcas'] ?? ''), true);
			if (!is_array($marcas)) {
				return json_encode(['ok' => false, 'texto' => 'Lote de marcas no válido.'], JSON_UNESCAPED_UNICODE);
			}
			return json_encode(['ok' => true, 'resultados' => $this->registrarMarcasLote($marcas)], JSON_UNESCAPED_UNICODE);
		}

		public function BuscarAlumno($alumnoid){
			$consulta_datos="SELECT S.sede_nombre, CASE WHEN alumno_estado = 'A' THEN 'Activo' WHEN alumno_estado = 'I' THEN 'Inactivo' ELSE 'Sin definir' END estado, Year(alumno_fechanacimiento) anio
					,CASE WHEN IFNULL(R.total, 0) > 0 THEN 1 ELSE 0 END pendiente,  IFNULL(R.total, 0) total
					,A.* 
					FROM sujeto_alumno A
					LEFT JOIN general_sede S ON S.sede_id = A.alumno_sedeid
					LEFT JOIN(
						SELECT COUNT(RP.pago_id) total, RA.alumno_id alumno
						FROM sujeto_alumno RA
						INNER JOIN alumno_pago RP ON RP.pago_alumnoid = RA.alumno_id
						WHERE RP.pago_estado = 'P'
						GROUP BY RA.alumno_id
					)R ON R.alumno = A.alumno_id
				WHERE A.alumno_id = :alumno";	
			$datos = $this->ejecutarConsulta($consulta_datos, [':alumno' => (int)$alumnoid]);
			return $datos;
		}

		/*
		| Las marcas del alumno POR SESIÓN, para su calendario (buscarAsistencia,
		| 2026-11-29). Desde la 106 un día puede tener dos marcas —arqueros a las
		| 16:00 con un profesor y equipo a las 17:00 con otro— y la pantalla tiene
		| que mostrar las dos para saber si el alumno está viniendo a cada una.
		|
		| Cada una: fecha, franja («1600-1700»; '' es la marca del día, de antes
		| de la 106), la hora para mostrar, la marca (P, A, J, F) y la clase: el
		| horario y el profesor del alumno en esa franja ese día de la semana,
		| según sus horarios ACTUALES ('' si ya no tiene clase a esa hora).
		*/
		public function sesionesAsistencia(int $alumnoid): array {
			$union = [];
			$p = [];
			for ($d = 1; $d <= 31; $d++) {
				$dd = str_pad((string)$d, 2, '0', STR_PAD_LEFT);
				$union[] = "SELECT asistencia_aniomes AS am, asistencia_franja AS franja, $d AS dia, asistencia_D$dd AS marca
				              FROM asistencia_asistencia
				             WHERE asistencia_alumnoid = :a$dd AND asistencia_D$dd IS NOT NULL AND asistencia_D$dd <> ''";
				$p[":a$dd"] = $alumnoid;
			}
			$filas = $this->ejecutarConsulta(implode("\n UNION ALL \n", $union), $p)->fetchAll();

			$txt = static fn($v) => trim(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			$clases = [];
			foreach ($this->ejecutarConsulta("SELECT D.detalle_dia AS dia, HR.hora_inicio AS inicio, HR.hora_fin AS fin,
						H.horario_nombre, H.horario_detalle, E.empleado_nombre
					FROM asistencia_asignahorario G
					INNER JOIN asistencia_horario H ON H.horario_id = G.asignahorario_horarioid AND H.horario_estado <> 'E'
					INNER JOIN asistencia_horario_detalle D ON D.detalle_horarioid = H.horario_id
					LEFT JOIN asistencia_hora HR ON HR.hora_id = D.detalle_horaid
					LEFT JOIN sujeto_empleado E ON E.empleado_id = D.detalle_profesorid
					WHERE G.asignahorario_alumnoid = :a", [':a' => $alumnoid])->fetchAll() as $r) {
				$franja = self::franjaDe($r['inicio'], $r['fin']);
				/* Un horario que se llama como su hora («16:00 - 18:00») no repite la hora: sólo su detalle. */
				$nombre = preg_replace('/\D/', '', $txt($r['horario_nombre'])) === str_replace('-', '', $franja) ? '' : $txt($r['horario_nombre']);
				$clases[(int)$r['dia']][$franja] = [
					'horario'  => implode(' · ', array_filter([$nombre, $txt($r['horario_detalle'])], 'strlen')),
					'profesor' => $txt($r['empleado_nombre']),
				];
			}

			$NOMBRE = ['P' => 'Presente', 'A' => 'Atraso', 'J' => 'Justificado', 'F' => 'Falta'];
			$hora = static fn(string $f) => preg_match('/^(\d\d)(\d\d)-(\d\d)(\d\d)$/', $f, $m) && $f !== '0000-0000'
				? "$m[1]:$m[2] – $m[3]:$m[4]" : '';
			$sesiones = [];
			foreach ($filas as $r) {
				$am = (int)$r['am'];
				$y = intdiv($am, 100); $m = $am % 100; $d = (int)$r['dia'];
				if (!checkdate($m, $d, $y)) { continue; }
				$fecha  = sprintf('%04d-%02d-%02d', $y, $m, $d);
				$franja = (string)$r['franja'];
				$marca  = strtoupper((string)$r['marca']);
				$clase  = $franja !== '' ? ($clases[(int)date('N', strtotime($fecha))][$franja] ?? null) : null;
				$sesiones[] = [
					'fecha' => $fecha, 'franja' => $franja, 'hora' => $hora($franja),
					'marca' => $marca, 'texto' => $NOMBRE[$marca] ?? $marca,
					'horario' => $clase['horario'] ?? '', 'profesor' => $clase['profesor'] ?? '',
				];
			}
			/* Por fecha y hora; la marca del día (sin hora) al final del día. */
			usort($sesiones, static fn($a, $b) => [$a['fecha'], $a['franja'] === '' ? '9' : $a['franja']] <=> [$b['fecha'], $b['franja'] === '' ? '9' : $b['franja']]);
			return $sesiones;
		}
		public function CalendarioEventos($alumnoid){
			// Consulta para obtener los eventos
			/* Las 31 subconsultas (una por dia del mes) se generan aqui en
			   lugar de escribirse a mano. Cada dia lleva SU marcador para no
			   depender de que PDO emule las preparaciones. */
			$union      = [];
			$parametros = [];
			for($d = 1; $d <= 31; $d++){
				$dd  = str_pad((string)$d, 2, '0', STR_PAD_LEFT);
				$par = ':a'.$dd;
				$union[] = "SELECT asistencia_aniomes, 'D$dd' AS dia, asistencia_D$dd AS valor
								FROM asistencia_asistencia
							   WHERE asistencia_D$dd IS NOT NULL
								 AND asistencia_alumnoid = $par";
				$parametros[$par] = (int)$alumnoid;
			}

			$consulta_evento = "SELECT      
									asistencia_aniomes AS anio_mes, 
									STR_TO_DATE(CONCAT(asistencia_aniomes, LPAD(SUBSTRING_INDEX(dia, 'D', -1), 2, '0')), '%Y%m%d') AS 'start', 
									STR_TO_DATE(CONCAT(asistencia_aniomes, LPAD(SUBSTRING_INDEX(dia, 'D', -1), 2, '0')), '%Y%m%d') AS 'end', 
									CASE 
										WHEN valor = 'P' THEN 'PRESENTE'
										WHEN valor = 'A' THEN 'ATRASO'
										WHEN valor = 'J' THEN 'JUSTIFICADO'
										WHEN valor = 'F' THEN 'FALTA'
									END AS title,
									CASE 
										WHEN valor = 'P' THEN '#007bff'
										WHEN valor = 'A' THEN '#ffc107'
										WHEN valor = 'J' THEN '#6c757d'
										WHEN valor = 'F' THEN '#dc3545'
									END AS color    
								FROM (
									SELECT asistencia_aniomes, dia, " . self::sqlMarcaCombinada('valor') . " AS valor
									  FROM (
								" . implode("\r\n UNION ALL \r\n", $union) . "
									  ) AS u
									 GROUP BY asistencia_aniomes, dia   /* dos sesiones el mismo día: un evento, la mejor marca (106) */
								) AS dias";

			$datos = $this->ejecutarConsulta($consulta_evento, $parametros);

			$eventos = array();

			if($datos->rowCount()>=0){
				while ($row = $datos->fetch()) {
					$eventos[]=[
						"title"=>$row['title'],
						"start"=>$row['start'],
						"end"=>$row['end'],
						"color"=>$row['color'],//"#2324ff",
					];		
				}
			}
			
			return json_encode($eventos);
		} 
	}
			
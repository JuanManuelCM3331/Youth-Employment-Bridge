# Contrato de datos de la agenda de entrevistas · versión 1

La agenda contiene una fila por entrevista en la fotografía restaurada, incluidas las canceladas. Se une cada entrevista con su cupo mediante `slot_id`. La hora y la versión del cupo corresponden al instante del corte. Dos entrevistas que compartieron un cupo pueden producir filas idénticas.

| Columna CSV | Campo BSON restaurado | Tipo BSON | Representación y significado |
|---|---|---|---|
| `inicio_utc` | `cupos_horario.starts_at` | Date | Instante programado en UTC. ISO 8601 con milisegundos y sufijo Z. |
| `estado` | `entrevistas_agendadas.status` | String | `confirmada` o `cancelada` al corte. |
| `version_cupo` | `cupos_horario.version` | Int32 | Entero en base diez. S08 inicia el cupo en 1 e incrementa la versión cuando cambia su estado. |

**Formato.** CSV UTF-8 con cabecera, comas y finales de línea CRLF, ordenado por `_id` de la entrevista. La cuenta lectora consulta el destino restaurado. La lista de tres columnas excluye identificadores personales, postulaciones, claves de operación, nombres y motivos en texto libre. El manifiesto registra el SHA-256 exacto del CSV.

**Nulos y ausencias.** Los tres campos exportados son obligatorios. Un nulo, un campo ausente, un estado desconocido o una referencia a un cupo inexistente invalida la exportación. En los documentos operativos, `id_operacion_cancelacion: null` significa que la reserva aún carece de una cancelación registrada. Un campo ausente indica que el documento no contiene ese atributo. El respaldo BSON conserva la distinción.

**Decimal128.** Representa un valor decimal exacto en BSON. La agenda S08 no incluye importes ni otras medidas decimales. El respaldo nativo preserva los valores Decimal128 si existen en otros atributos. Para añadir una columna decimal al CSV habría que versionar el contrato y documentar su unidad y escala.

El estado de la cita describe la agenda al corte. No acredita asistencia.

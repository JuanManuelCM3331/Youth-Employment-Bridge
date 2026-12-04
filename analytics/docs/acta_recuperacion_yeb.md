# Acta de Recuperación y Exportación · Issue #18

Ensayo sintético del caso S08. En la inspección previa de `yeb_analytics_p05` había tres franjas y cero entrevistas u operaciones. Para esta evidencia, el servicio S08 generó la primera reserva, su cancelación y una nueva reserva sobre el mismo cupo en `yeb_interviews`.

Corte UTC: 2026-12-04T13:18:36.229817+00:00. Origen: `yeb_interviews`. Destino limpio: `yeb_interview_restored`.

SHA-256 del respaldo BSON comprimido: `783c289b4ed55c70094119a941a99f2a42534909254baad30e467d82c97a51db`.

| Colección | Origen | Destino |
|---|---:|---:|
| cupos_horario | 1 | 1 |
| entrevistas_agendadas | 2 | 2 |
| operaciones_audit | 3 | 3 |

Diferencias de contenido BSON: **0**. La cuenta analítica recibió Unauthorized (13) en origen y destino.
El servicio devolvió la respuesta histórica de `OP-RES-CAN-01` sin modificar las colecciones.
La cancelación conserva su historial y el cupo referencia la reserva confirmada.

Las citas congeladas reflejan el estado al corte. No garantizan asistencia ni realización futura.

Una segunda instancia vacía recuperó el ZIP publicado mediante `--restore`. El manifiesto y el CSV resultantes coincidieron byte a byte con los de la primera ejecución.

[Respaldo BSON](../outputs/recuperacion_s09/entrevistas_bson.zip) · [Manifiesto](../outputs/recuperacion_s09/manifiesto.json) · [Agenda CSV](../outputs/recuperacion_s09/agenda.csv) · [Contrato](contrato_exportacion_yeb.md)

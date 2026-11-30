# Calendario editorial

_Campañas → Calendario_ (`/calendar`). Lo ven todos los que pueden ver campañas; planificar requiere poder editarlas.

## Qué muestra

Un mes por pantalla (lunes a domingo), en la zona horaria de la organización:

| Color                 | Qué es                                    | Fecha que se usa          |
| --------------------- | ----------------------------------------- | ------------------------- |
| Verde                 | Enviada                                   | fin del envío             |
| Celeste               | En curso (enviando, prueba A/B, en pausa) | inicio del envío          |
| Azul                  | Programada                                | fecha y hora programadas  |
| Ámbar, borde punteado | Prevista: un borrador con fecha prevista  | fecha prevista (sin hora) |
| Gris tachado          | Cancelada o fallida                       | última fecha conocida     |

El historial de Mailchimp se muestra atenuado y se puede ocultar. En teléfonos, el mes se ve como una agenda por día.

Al abrir una campaña se ven el asunto, la audiencia, quién la creó, los destinatarios y su **puntaje Smart Brevity**, con enlaces para editarla o verla.

## Planificar

- **Planificar** (o el **+** de un día) crea un borrador con nombre y **fecha prevista**, con los mismos valores por defecto que «Nueva campaña».
- Los **borradores sin fecha** aparecen al lado: se arrastran a un día o se abre cada uno para elegir la fecha.
- Un borrador con fecha se puede **arrastrar a otro día** o cambiar desde su panel (también **Quitar fecha**).

La fecha prevista **solo organiza el calendario**: no programa ni envía nada. El envío se sigue programando desde la campaña, y las campañas programadas o enviadas no se pueden mover desde el calendario. Cada cambio queda en la auditoría.

## Puntaje guardado

Cada campaña guarda el puntaje Smart Brevity de su versión A (`campaigns.brevity_score`), que se actualiza al guardar el contenido, la configuración o el asunto. Las campañas del historial de Mailchimp no tienen puntaje.

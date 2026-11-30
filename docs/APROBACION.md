# Comentarios y aprobación de campañas

## Activarla

_Administración → Organización → Aprobación de campañas → **Exigir aprobación antes de enviar**_. Está apagada por defecto. Con ella apagada, comentar y pedir aprobación siguen funcionando, pero no bloquean el envío.

## Quién aprueba

- El permiso **Aprobar campañas** (`campaigns.approve`). Los **administradores** ya lo tienen; a cualquier otro usuario se le da en _Usuarios → editar → «Puede aprobar campañas»_ (por ejemplo, a una directora con rol de solo lectura).
- **Nadie aprueba una campaña que creó o que envió a aprobación**, aunque tenga el permiso.
- Quien aprueba sin poder editar puede abrir el paso **Revisión**, ver la vista previa, comentar, aprobar o pedir cambios, pero no editar ni enviar.

## El flujo

1. Quien prepara la campaña abre **Revisión** y pulsa **Pedir aprobación** (con una nota opcional). Se avisa por correo a quienes pueden aprobar.
2. Quien aprueba la revisa (vista previa, lista de verificación, puntaje Smart Brevity) y pulsa **Aprobar** o **Pedir cambios** (con una nota obligatoria). Se avisa por correo a quien la pidió.
3. Con la aprobación vigente, la lista de verificación marca «Aprobada por…» y se puede enviar o programar.

La lista **Campañas → Por aprobar** reúne las pendientes.

## Cuándo se anula

La aprobación queda ligada a una huella de lo aprobado: **asunto, texto de vista previa, remitente, respuesta a, contenido y las versiones A/B**. Cualquier cambio en eso después de aprobar:

- la devuelve a **Por aprobar** y lo deja anotado en el historial;
- si la campaña estaba **programada** y la organización exige aprobación, la devuelve a **borrador** (se cancela la programación) hasta que se apruebe de nuevo.

Cambiar la audiencia, las etiquetas o la conexión **no** anula la aprobación. La comprobación final ocurre en la lista de verificación, que también se ejecuta cuando llega la hora de una campaña programada: si la aprobación no coincide, no se envía.

Las automatizaciones no pasan por aprobación.

## Comentarios

En **Revisión**, editores y aprobadores comparten un historial con los comentarios y los eventos (pedida, aprobada, cambios pedidos, anulada). Todo queda también en la auditoría.

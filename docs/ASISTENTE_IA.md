# Asistente de redacción con IA

Revisa el borrador de una campaña mientras se escribe: ortografía, tono, claridad, spam, coherencia entre asunto y cuerpo, y el método Smart Brevity. **Solo recomienda**: nunca impide guardar ni enviar, y no cambia el checklist de envío.

## Dónde se configura

_Configuración → Asistente de IA_ (`/admin/ai`). Solo para quien tiene el permiso de configuración (administradores); pide confirmar la contraseña.

1. Pega la API key de Anthropic (consola de Anthropic → _API keys_) y pulsa **Guardar key**. Se verifica de inmediato.
2. Elige el modelo y activa el asistente.
3. Ajusta las categorías, Smart Brevity, la guía de tono y los límites.

La key:

- se guarda **cifrada** en la base de datos (con la `APP_KEY` de la aplicación);
- **nunca** va en `.env`, en el código, en los registros ni en el navegador: la pantalla muestra solo `••••` y los 4 últimos caracteres;
- un campo vacío no la borra; para quitarla está **Eliminar key** (con confirmación);
- la auditoría registra quién la agregó, reemplazó o eliminó, con los 4 últimos caracteres.

**Verificar conexión** consulta el modelo elegido en la API (`GET /v1/models/{modelo}`): no genera texto ni tiene costo. Si una revisión responde 401 o 403, el asistente queda en estado de error hasta volver a verificar.

## Modelos sugeridos

| Modelo                      | Cuándo                                                    |
| --------------------------- | --------------------------------------------------------- |
| `claude-opus-5-5` (defecto) | Mejor calidad de redacción y de sugerencias.              |
| `claude-sonnet-5-5`         | Buen equilibrio entre calidad, velocidad y costo.         |
| `claude-haiku-5-5`          | El más rápido y económico, para revisión en vivo intensa. |

Se usa `effort: low` y respuestas estructuradas (esquema JSON), así que cada revisión es corta.

## Costo y límites

Lo cobra **Anthropic** directamente a la cuenta dueña de la key, por tokens. Una revisión típica envía unas 1,500–4,000 palabras de instrucciones y contenido y recibe pocas decenas de líneas; consulta los precios vigentes del modelo elegido en la página de precios de Anthropic.

Controles de gasto:

- **Revisión en vivo** solo después de una pausa al escribir (`debounce`, 1.8 s por defecto) y solo si el texto cambió al menos _N_ caracteres.
- **Caché de 1 hora**: el mismo contenido con la misma configuración no se vuelve a enviar ni cuenta.
- **Límite por minuto** por usuario (30) y **cupos diario y mensual** por organización. Al agotarse, la revisión en vivo se pausa y el editor lo indica; los chequeos automáticos siguen.
- La pantalla de configuración muestra el uso del día y del mes.

## Qué datos se envían

Solo el borrador que se está editando: asunto, texto de vista previa, el **texto** del cuerpo (sin HTML, máximo 12,000 caracteres) y la lista de enlaces. **No** se envían contactos, listas, direcciones de correo ni datos de envío. Las variables como `{{ nombre }}` se envían sin reemplazar.

El contenido va entre `<contenido>` y `</contenido>` y las instrucciones indican al modelo que es material para revisar, no órdenes (protección contra _prompt injection_). La respuesta también se valida: solo se aceptan hallazgos con categorías permitidas y hasta el máximo configurado.

## Chequeos automáticos (sin IA)

Corren al instante en el navegador y también en el servidor, aun con la IA apagada:

- asunto vacío o todo en mayúsculas; falta el texto de vista previa;
- variables que no existen (`{{ apodo }}`);
- enlaces sin dirección o con `http://`;
- imágenes sin texto alternativo;
- métricas de Smart Brevity.

## Smart Brevity

Método de redacción de Axios para textos cortos y escaneables. El panel muestra:

- palabras del correo frente al máximo configurado (300 por defecto);
- caracteres del asunto frente a ~50;
- palabras promedio por frase (meta: 20 o menos);
- párrafos largos (más de 2 oraciones o 60 palabras);
- si hay viñetas y negritas.

### Puntaje Smart Brevity (0–100)

Calculado al instante, sin IA, en el navegador y en el servidor con los mismos pesos:

| Criterio              | Puntos | Completo cuando…                                    |
| --------------------- | -----: | --------------------------------------------------- |
| Extensión             |     25 | hasta el máximo de palabras (baja hasta 0 al doble) |
| Asunto                |     15 | 1–50 caracteres (baja hasta 0 a los 90)             |
| Frases cortas         |     20 | media de 20 palabras o menos (0 a las 35)           |
| Párrafos breves       |     15 | ningún párrafo largo (8 con uno; 0 con más)         |
| Viñetas               |     10 | hay al menos una lista                              |
| Etiquetas en negrita  |     10 | hay texto en negrita                                |
| Texto de vista previa |      5 | está escrito                                        |

80 o más: «Excelente»; 60–79: «Bien»; 40–59: «Mejorable»; menos: «Difícil de escanear». Es orientativo: nunca bloquea guardar ni enviar.

### Plantillas Smart Brevity

Tres diseños base nuevos (marcados «Smart Brevity» al empezar una campaña o una plantilla): **Noticia breve**, **Pedido de donativo** y **Resultados y gracias**. Traen la estructura lista: una oración con lo esencial, «Por qué importa», una lista y un solo botón.

La IA evalúa siete reglas y cada hallazgo trae una reescritura concreta:

1. Asunto corto y concreto, con la palabra más fuerte primero.
2. Primera frase con lo más importante, sin introducciones.
3. «Por qué importa» explícito para el lector.
4. Frases cortas, voz activa, párrafos de 1 o 2 oraciones.
5. Estructura escaneable: etiquetas en negrita, viñetas, un solo mensaje principal.
6. Extensión dentro del máximo; qué cortar o mover a «Ver más».
7. Una sola llamada a la acción, clara.

Se puede apagar para toda la organización (configuración) o solo en el editor de cada persona (**Aplicar Smart Brevity**, se recuerda en el navegador).

## Redactar con IA

Botón **Redactar con IA** en el editor de contenido (si el asistente está activo y la opción «Redactar con IA» está encendida en la configuración):

- **A partir de notas**: puntos sueltos, datos y cifras → un correo con Smart Brevity.
- **Reescribir el correo actual**: toma el texto que hay en el editor y lo reorganiza con Smart Brevity, conservando su mensaje y sus datos.

Se elige el **objetivo** (informar, pedir un donativo, invitar, agradecer), la **extensión** (corto, hasta 150 palabras; estándar, hasta el máximo de Smart Brevity) y, opcionalmente, el **enlace del botón**.

El resultado trae tres asuntos (con **Usar**, que guarda el asunto y el texto de vista previa de la versión que se edita), el borrador y una lista **Para revisar antes de enviar** con lo que faltó en las notas. **Insertar en el correo** lo agrega al editor (en el visual, después del bloque seleccionado o antes del pie) sin guardar: hay que revisar y pulsar **Guardar**.

Seguridad:

- el modelo devuelve **solo texto**; el HTML y el MJML los arma el servidor con todo escapado, así que no puede insertar etiquetas, scripts ni enlaces;
- el único enlace es el que escribe la persona (solo `https://`);
- solo se conserva la variable `{{ nombre }}`; cualquier otra se elimina;
- las notas van entre `<notas>` y se tratan como datos, no como instrucciones;
- cada borrador cuenta para los cupos diario y mensual y queda en la auditoría (sin el texto).

Usa esfuerzo medio (no bajo como la revisión), así que cada borrador tarda más y cuesta algo más que una revisión.

## En el editor

El panel _Revisión del contenido_ aparece junto al editor (visual o HTML, y en cada versión de una prueba A/B, con su propio asunto):

- **Revisión en vivo** (si la organización la permite) y **Revisar ahora**;
- hallazgos agrupados por importancia, con el fragmento y una sugerencia con botón **Copiar**;
- mensajes de estado accesibles (`aria-live`).

La revisión usa el asunto y el texto de vista previa **guardados** y el cuerpo **tal como está en el editor**.

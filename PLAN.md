# Plan — Asistente IA de atención al cliente (WhatsApp primero)

Bot de atención al cliente 24/7 sobre la **WhatsApp Business Cloud API**, con una **IA integrada** que entiende
texto libre y maneja carta, pedidos, reservas, campañas y atención. Caso de uso inicial: **pedidos en un restaurante**.

La IA es un **núcleo independiente del canal**: WhatsApp es solo el primer canal. Más adelante, una página web
(chat embebido + web de pedidos/reservas) se conecta al mismo núcleo y a los mismos datos.

---

## 1. Decisiones tomadas

| Tema | Decisión |
|---|---|
| Backend | **Symfony 7.4** (LTS) con **PHP 8.5.13** |
| Base de datos | **PostgreSQL** |
| Estado de sesión, colas, deduplicación | **Redis** |
| Web (fase 6) | **Next.js con JavaScript y SCSS** (sin TypeScript) |
| IA para pruebas | **Claude Haiku 5.5**, comparándolo con **Claude Sonnet 5.5** |
| País / moneda | **Colombia**: piloto en **COP**; oferta en **USD** para clientes del exterior |

Pendiente de confirmar:
- Panel del restaurante: propuesta **EasyAdmin** (dentro de Symfony).
- Pasarela de pago para el piloto en Colombia: candidatas **Wompi** o **Bold**.

---

## 2. Restricciones de WhatsApp y Meta (definen el diseño)

- **Ventana de 24 h**: dentro de las 24 h desde el último mensaje del cliente se responde libremente; fuera de ella
  solo con **plantillas aprobadas** por Meta.
- **Costo de Meta (por mensaje)**: responder al cliente dentro de la ventana es gratis; las plantillas de utilidad
  dentro de la ventana también; utilidad fuera de ventana y **marketing** se cobran según país (consultar la tabla
  oficial de Meta antes de cotizar).
- **Política de IA (desde enero de 2026)**: no se permiten chatbots de IA de propósito general; un asistente
  **limitado al negocio** (pedidos, soporte, reservas) sí está permitido.
- **Webhook**: endpoint HTTPS público, verificación inicial (`hub.challenge`), firma `X-Hub-Signature-256`
  obligatoria, responder 200 rápido y procesar después; los eventos pueden llegar duplicados (deduplicar por id).
- **Campañas**: los mensajes proactivos solo con plantillas aprobadas y a clientes que hayan aceptado (opt-in).
- **Desarrollo**: número de prueba de Meta (hasta 5 destinatarios registrados) y túnel HTTPS (cloudflared o ngrok).

---

## 3. Arquitectura: núcleo de IA + canales como adaptadores

```
  CANALES (adaptadores)            NÚCLEO (agnóstico de canal)               DATOS
 ┌───────────────────────┐
 │ WhatsApp (ahora)      │──┐    ┌──────────────────────────────┐
 └───────────────────────┘  ├──> │ Motor de conversación (IA)   │      ┌───────────────┐
 ┌───────────────────────┐  │    │ - entiende texto libre       │ ───> │ Servicios de  │ ──> PostgreSQL
 │ Chat web (fase 6)     │──┤    │ - usa herramientas (tools)   │      │ negocio:      │
 └───────────────────────┘  │    │ - mantiene contexto          │      │ carta,        │ ──> Redis
 ┌───────────────────────┐  │    └──────────────────────────────┘      │ pedidos,      │
 │ Instagram/Telegram    │──┘                                          │ reservas,     │
 │ (opcional)            │                                             │ clientes,     │
 └───────────────────────┘                                             │ campañas,     │
 Web Next.js (carta/pedir/reservar) ──── API ────────────────────────> │ pagos         │
 Panel del restaurante ───────────────── API ────────────────────────> └───────────────┘
```

**Capas**

1. **Adaptadores de canal** — traducen. Entrada: mensaje del canal → `IncomingMessage` común
   (canal, cliente, texto, ubicación, adjuntos). Salida: `OutgoingReply` genérico (texto, opciones, tarjetas)
   → formato del canal (en WhatsApp: botones, listas, plantillas, regla de 24 h).
2. **Núcleo de IA** — Claude con *tool use*. No sabe de qué canal viene el mensaje.
3. **Servicios de negocio** — carta, pedidos, reservas, clientes, campañas, pagos; expuestos como API y usados por
   la IA, el panel y la futura web.

**Multi-cliente (multi-tenant) desde el inicio**: cada restaurante tiene su carta, número, horarios, tono de la IA,
pasarela y panel sobre el mismo sistema. Vender a un cliente nuevo = configuración, no desarrollo.

### Estructura del backend (Symfony)

```
backend/src/
  Core/                     # núcleo agnóstico de canal
    Message/                # IncomingMessage, OutgoingReply
    ConversationEngine.php  # contrato del motor (fase 0: eco; fase 1: IA)
  Channel/
    WhatsApp/               # adaptador: webhook, firma, mapeo, cliente de la Graph API
  Domain/                   # (fase 1+) carta, pedidos, reservas, clientes...
```

---

## 4. La IA y sus herramientas

La IA **nunca inventa** precios, platos ni horarios: todo sale de herramientas que consultan la base de datos.

| Área | Herramientas |
|---|---|
| Carta / catálogo | buscar platos, categorías, detalle y modificadores, recomendar |
| Pedidos | añadir/quitar del carrito, ver carrito, calcular envío, crear pedido, estado, repetir último pedido |
| Reservas | disponibilidad, crear, modificar, cancelar |
| Pagos | generar link de pago, consultar estado del pago |
| Información | horarios, ubicación, zonas, alérgenos, preguntas frecuentes |
| Campañas | suscribirse/darse de baja, aplicar cupón |
| Atención | pasar a una persona, registrar queja |

**Reglas de seguridad**
- Solo temas del restaurante (política de Meta).
- Confirmación explícita antes de crear pedido, reserva o pago.
- Resistente a manipulación ("ignora tus reglas…"): precios y disponibilidad siempre desde la base de datos.
- Escala a una persona tras dos malentendidos o si el cliente está molesto.
- Registro de cada acción para auditoría.

**Campañas**: la IA redacta la plantilla y propone segmentos; una persona aprueba antes de enviar. Las respuestas
de los clientes a la campaña las atiende la IA.

### Modelo y costo de IA (precios por millón de tokens)

| Modelo | Entrada | Salida | Rol |
|---|---|---|---|
| Claude Haiku 5.5 (`claude-haiku-5-5`) | 0,10 USD | 0,50 USD | Modelo de pruebas principal |
| Claude Sonnet 5.5 (`claude-sonnet-5-5`) | 2 USD | 10 USD | Comparación de calidad |
| Claude Opus 5.5 (`claude-opus-5-5`) | 4 USD | 20 USD | Referencia de máxima calidad |

Estimación por conversación de pedido (~10 turnos, con caché de prompt): Haiku < 1 centavo de dólar;
Sonnet ~3–10 centavos. Se medirá con conversaciones reales en la fase 1. El modelo es configurable.

Ejecución: **Messages API con tool use**, con el ciclo y las herramientas en nuestro servidor (menor latencia y
control de los datos).

---

## 5. Funcionalidades

**Pedidos (núcleo)**: carta por categorías, texto libre ("2 hamburguesas dobles sin pepinillo"), carrito,
modificadores, recoger o domicilio, dirección o ubicación, validación de zona y costo de envío, resumen y
confirmación, pago contra entrega o link de pago, estados con notificación (recibido → en preparación → en camino →
entregado), horario y pedidos programados, pase a una persona.

**Más adelante**: catálogo nativo de WhatsApp, WhatsApp Flows, reservas, repetir pedido, cupones y campañas,
encuesta de satisfacción, notas de voz, multi-idioma, varias sedes, estadísticas, integración con POS y
facturación electrónica (DIAN).

**Panel del restaurante**: pedidos en tiempo real, cambio de estado, edición de carta, bandeja de conversaciones
para el pase a una persona, horarios, zonas y mensajes.

---

## 6. Fases

| Fase | Contenido | Resultado |
|---|---|---|
| **0. Base** | App en Meta, número de prueba, proyecto Symfony con las capas, webhook con verificación y firma, respuesta en eco, PostgreSQL y Redis en Docker | Mensajes que entran y salen |
| **1. Núcleo IA + pedidos por WhatsApp** | Motor con Claude (Haiku vs Sonnet), herramientas de carta/carrito/pedido, cola asíncrona (Messenger + Redis), deduplicación, reglas de seguridad, medición de costo | Bot que toma pedidos en texto libre |
| **2. Panel y operación** | Panel (EasyAdmin), estados con notificación, edición de carta, pase a una persona, links de pago (Wompi/Bold) | Vendible |
| **3. Reservas** | Disponibilidad, reservas, recordatorios con plantilla | |
| **4. Campañas** | Segmentos, plantillas redactadas por IA y aprobadas por persona, cupones, encuesta | |
| **5. Extras WhatsApp** | Catálogo nativo, Flows, notas de voz | |
| **6. Canal web** | Next.js (JS + SCSS): chat embebido sobre el mismo núcleo, web de carta/pedidos/reservas sobre la misma API, cuenta de cliente vinculada a su número | Web conectada a la misma IA |
| **7. Producción y multi-cliente** | Alta de restaurantes, número verificado, verificación del negocio en Meta, monitorización, copias de seguridad, aviso de privacidad (Ley 1581 de 2012, habeas data) | Escalar ventas |

---

## 7. Opciones de venta (resumen)

Precios orientativos; ajustar al mercado. Piloto en COP, clientes del exterior en USD.

| Opción | Incluye | Implementación | Mensual |
|---|---|---|---|
| **1. Asistente IA en WhatsApp** | Pedidos en texto libre, carta, info, pase a persona, panel mínimo | 600–1.200 USD | 40–80 USD + IA + Meta |
| **2. IA + Panel + Reservas** | Lo anterior + panel, estados, pagos en línea, reservas, historial, encuesta | 1.500–3.000 USD | 80–150 USD + IA + Meta |
| **3. IA completa** | Lo anterior + campañas, catálogo nativo, Flows, varias sedes, integraciones | 3.500–7.000 USD | 150–300 USD + IA + Meta |
| **Complemento: web conectada** | Web de carta/pedidos/reservas + chat IA embebido, mismo cerebro y datos | a cotizar | a cotizar |

Modelo alternativo: suscripción sin costo inicial (100–250 USD/mes con permanencia mínima).

**Personalizable**: nombre y tono del asistente, carta y modificadores, horarios, zonas y envíos, pedido mínimo,
pasarela de pago, mensajes y plantillas, pasos del flujo (propina, factura con NIT), integraciones.

**El cliente aporta**: cuenta de Meta Business verificada, número exclusivo para el bot, carta con precios y fotos,
horarios, zonas y datos de su pasarela.

La propuesta comercial para clientes queda para más adelante.

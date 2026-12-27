# -*- coding: utf-8 -*-
"""Pieza 12 del kit: la presentación completa, con el diseño, los textos y la letra (Lato) que corrigió EL CLIENTE.

    python herramientas/kit-de-prospeccion/presentacion_lato.py

Sale de vault/cliente/recibido/2026-12-27/. Escribe en vault/cliente/kit-de-prospeccion/:
- 12-presentacion-completa.pdf: desde HTML con Chrome, con la letra incrustada.
- 12-presentacion-completa.pptx: una imagen por lámina y las notas del orador.
- 12-notas-para-presentar.pdf: las mismas notas en papel.

Lato se usa solo en el kit; el manual de marca y la app siguen con Nunito y Source Sans 3. Las pantallas (pantallas/)
se recortaron del PDF del cliente: su fondo durazno es del kit, no un cambio de la app.

Las condiciones comerciales van aquí y no en pendientes.json, porque las demás piezas todavía no se actualizan. Al
pasarles este diseño, se mueven a pendientes.json. La pieza 13 (presentaciones_por_tipo.py) toma de aquí las láminas,
las condiciones y el armado.
"""
import base64
import io
import os
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)

from base import ICONOS, RAIZ, documento, e, lockup, pendiente  # noqa: E402
from presentacion_completa import CHROME  # noqa: E402

SALIDA = os.path.join(RAIZ, 'vault', 'cliente', 'kit-de-prospeccion')
NOMBRE = '12-presentacion-completa'
LEMA = 'con seguridad y puntualidad de tu cel a tu closet'
NOTA_PANTALLAS = 'Diseño de las pantallas de la app. La versión final puede cambiar en detalles.'

# Como las escribió EL CLIENTE en su PDF. El 0.005 % está por confirmar: son $0.005 por cada $100 (DD-020).
COMISION_FUNDADORAS = '0.005 %'
COMISION_REGULAR = '5 %'
PLAZO_FUNDADORAS = 'el primer año'

GRAFICA = ('<svg class="icono" viewBox="0 0 32 32"><path d="M4 28h24" stroke="#2E86AB" stroke-width="2" stroke-linecap="round"/>'
           '<rect x="6" y="18" width="5" height="8" fill="#A8D5E2"/><rect x="13.5" y="12" width="5" height="14" fill="#E8C547"/>'
           '<rect x="21" y="5" width="5" height="21" fill="#2E86AB"/></svg>')


def tel(nombre, rotulo):
    with open(os.path.join(AQUI, 'pantallas', nombre + '.png'), 'rb') as f:
        datos = base64.b64encode(f.read()).decode('ascii')
    return '<figure><img alt="" src="data:image/png;base64,%s"><figcaption>%s</figcaption></figure>' % (datos, e(rotulo))


def nota_pantallas():
    return '<p class="nota-p">%s</p>' % e(NOTA_PANTALLAS)


def con_pantallas(titulo, parrafos, telefonos, extra=''):
    return '<div class="dos t%d"><div class="cielo"><h1>%s</h1>%s%s</div>%s</div>%s' % (
        len(telefonos), e(titulo), ''.join('<p>%s</p>' % e(p) for p in parrafos), extra,
        ''.join(tel(n, r) for n, r in telefonos), nota_pantallas())


def numerados(textos):
    return '<div class="filas">%s</div>' % ''.join(
        '<div class="fila"><i>%d</i><p>%s</p></div>' % (n, e(t)) for n, t in enumerate(textos, 1))


# Cada lámina: (sección, html del cuerpo, notas para quien presenta).
def laminas():
    contacto = pendiente('contacto').replace(', ', ' · ')
    L = []
    L.append(('Durango · Torreón · Matamoros',
              '<div class="dos port"><div class="azul"><h1>Lavandi: pedidos de lavandería y tintorería a domicilio</h1>'
              '<p>Usted lava como sabe.<br>Lavandi le acerca los pedidos.</p></div>%s</div>' % tel('portada', 'Detalle del pedido'),
              'Preséntese con su nombre y diga para qué viene: invitar al negocio a ser de los primeros en Lavandi. '
              'Pida 10 minutos. Si el dueño no está, pregunte cuándo puede volver; la persona que decide es el dueño.'))
    L.append(('Conversación',
              '<h1>Para empezar la plática</h1><p class="sub">Antes de enseñar la aplicación, escuche cómo trabaja hoy.</p><div class="cuatro">%s</div>' % ''.join(
                  '<div><b>%02d</b><p>%s</p></div>' % (n, e(q)) for n, q in enumerate([
                      '¿Cómo le llegan hoy sus clientes?', '¿Recibe pedidos a domicilio? ¿Cómo los organiza?',
                      '¿Cómo le avisa a su cliente que su ropa ya está lista?',
                      '¿Cómo le cobra: en la puerta, al entregar, por transferencia?'], 1)),
              'Haga las preguntas y deje hablar. Lo que conteste lo anota en la hoja de visita (pieza 6): sirve para saber '
              'si a los negocios les interesa Lavandi. No discuta; escuche y use lo que diga en las láminas que siguen.'))
    L.append(('El modelo',
              '<h1>Qué es Lavandi</h1><p class="sub">Una aplicación para pedir lavandería, tintorería y planchaduría a domicilio.</p>'
              '<div class="tres">%s</div><div class="banda">Lavandi conecta al cliente con sus negocios socios.</div>' % ''.join(
                  '<div><div class="cab"><i>%d</i>%s</div><h3>%s</h3><p>%s</p></div>' % (n, ICONOS[ic], e(t), e(x)) for n, (ic, t, x) in enumerate([
                      ('pedidos', 'El cliente', 'Pide desde su celular, elige el servicio y la hora de recolección, y paga en la aplicación de Lavandi.'),
                      ('nombre', 'Su negocio', 'Su lavandería o tintorería recibe el pedido, realiza el servicio y avisa en qué etapa se encuentra.'),
                      ('cobro', 'Lavandi', 'Organiza los pedidos, cobra al cliente y le paga a la lavandería o tintorería socia.')], 1)),
              'La idea central: Lavandi no compite con el negocio ni lava ropa. La lavandería o tintorería sigue haciendo el '
              'servicio; Lavandi le lleva pedidos de gente que lo quiere a domicilio.'))
    L.append(('Avance de la aplicación',
              '<h1>Ya completamos un pedido de prueba</h1><p class="sub">Un pedido completo, de principio a fin.</p><div class="cinco">%s</div>'
              '<div class="caja-azul">Una sola aplicación, para iPhone y Android.<br>Las lavanderías y tintorerías que se suman ahora son fundadoras.</div>' % ''.join(
                  '<div><i>%d</i><p>%s</p></div>' % (n, e(t)) for n, t in enumerate([
                      'El cliente pidió', 'Pagó (pago de prueba)', 'La lavandería o tintorería realizó el servicio',
                      'El repartidor entregó', 'El cliente calificó'], 1)),
              'Esto no es una idea en papel: la aplicación ya completó un pedido de prueba, con un pago de prueba. Todavía no '
              'está abierta al público. Si preguntan cuándo abre, diga que le avisará en cuanto abra en su ciudad. No dé una fecha.'))
    L.append(('Experiencia del cliente',
              '<h1>Así pide su cliente</h1><p class="sub">Desde su celular, en tres pasos.</p><div class="tels">%s</div>%s' % (''.join([
                  tel('inicio', '01 · Ve lavanderías cercanas'), tel('horario-de-recoleccion', '02 · Elige la hora de recolección'),
                  tel('seguimiento', '03 · Ve en qué va su pedido')]), nota_pantallas()),
              'Enseñe que para el cliente es fácil: busca, elige hora y sigue su pedido. Señale que en la primera pantalla '
              'aparece el nombre de cada lavandería: su negocio se ve con su nombre.'))
    L.append(('Gestión de pedidos', con_pantallas('Así le llega el pedido a usted', [
        'El pedido llega a su celular con la dirección, el servicio y la hora de recolección.',
        'Usted decide: lo acepta, o lo rechaza y dice por qué.'],
        [('detalle-del-pedido', 'Detalle del pedido'), ('rechazo', 'Si no puede, lo rechaza')]),
              'Lo importante para el dueño: nadie le impone pedidos. Si está lleno o no hace ese servicio, lo rechaza '
              'y escribe el motivo.'))
    L.append(('Seguimiento', con_pantallas('Avisa en qué va, con un botón', [
        'Cada vez que avanza, toca un botón. Su cliente ve el estado del pedido desde su celular.'],
        [('marcar-listo', 'Marcar como listo')], '<ol>%s</ol>' % ''.join(
            '<li><b>%d</b>%s</li>' % (n, e(t)) for n, t in enumerate(['Recolectado', 'En proceso', 'Listo', 'En proceso de entrega'], 1))),
              'Conecte con lo que contestó al inicio: si dijo que avisa por WhatsApp o por teléfono, aquí lo hace con un '
              'solo botón y el cliente se entera solo.'))
    L.append(('Flexibilidad', con_pantallas('Usted pone su horario', [
        'Decide qué días y en qué horas recibe pedidos.', 'Y se compromete a entregar a la hora estipulada.'],
        [('perfil-y-horarios', 'Perfil y horarios')]),
              'A los dueños les preocupa que les lleguen pedidos que no pueden atender: ellos controlan cuándo reciben. '
              'A cambio, se comprometen a cumplir la hora. Ese compromiso es del negocio con Lavandi: no diga que la '
              'aplicación ya programa la hora de entrega.'))
    L.append(('Control del negocio', con_pantallas('Sus números, siempre a la mano', [
        'Cuántos pedidos lleva en el día y en la semana, cuánto ha ingresado y cómo lo califican. Cada pedido queda en su historial, con su monto.'],
        [('estadisticas', 'Sus estadísticas'), ('historial', 'Su historial')]),
              'Los números de las pantallas son de ejemplo. No diga que va a tener esa cantidad de pedidos: '
              'enseñe que podrá ver los suyos.'))
    L.append(('Identidad del negocio', con_pantallas('Su negocio, con su propio nombre', [
        'Registre su nombre, dirección, foto, horario y servicios: lavandería, tintorería y planchaduría, si la ofrece.',
        'El cliente conoce su negocio y sus calificaciones.'], [('alta', 'El alta de la lavandería')]),
              'Lavandi no esconde al negocio detrás de una marca: su nombre se ve. Para uno de barrio eso es darse a '
              'conocer en más colonias.'))
    L.append(('Beneficios',
              '<h1>Lo que gana su lavandería o tintorería</h1><div class="benef">%s</div>' % ''.join(
                  '<div><b>%d</b>%s<h3>%s</h3><p>%s</p></div>' % (n, ic, e(t), e(x)) for n, (ic, t, x) in enumerate([
                      (ICONOS['cobro'], 'Cobra sin perseguir pagos', 'El cliente paga en la aplicación.'),
                      (ICONOS['pedidos'], 'Sus pedidos en un solo lugar', 'Acepta, rechaza y actualiza el estado.'),
                      (GRAFICA, 'Controle sus ingresos', 'Consulte sus estadísticas del día y la semana.'),
                      (ICONOS['horario'], 'Usted manda en su horario', 'Decide cuándo recibe pedidos.'),
                      (ICONOS['nombre'], 'Su nombre a la vista', 'El cliente conoce su negocio.')], 1)),
              'Resuma en cinco ideas. Si la persona solo se va a quedar con una lámina, que sea esta.'))
    L.append(('Condiciones comerciales',
              '<h1>Lo que cuesta, con claridad</h1><div class="cond"><div><div class="cif az"><strong>%s</strong><p>Comisión para fundadoras '
              'durante %s.<br>Comisión regular: %s</p></div><div class="cif am"><strong>$40 / kg</strong><p><b>En casi todas las prendas</b></p></div></div>'
              '<div class="lista">%s</div></div><div class="aviso">No garantizamos un número de pedidos. Le prometemos lo que sí depende de nosotros.</div>' % (
                  e(COMISION_FUNDADORAS), e(PLAZO_FUNDADORAS), e(COMISION_REGULAR), ''.join('<h3>%s</h3><p>%s</p>' % (e(a), e(b)) for a, b in [
                      ('Precio del lavado o planchado', 'Lavandi establece los precios según el servicio. Algunas prendas tienen precio propio en la lista.'),
                      ('Recolección y entrega', 'Repartidores de Lavandi o personal propio de las lavanderías y tintorerías que ya entregan a domicilio.'),
                      ('Pago a la lavandería o tintorería', 'Cada semana.')])),
              'Lea cada renglón tal como está. No ofrezca descuentos ni cifras que no estén aquí. Si le preguntan algo que '
              'no está, anótelo y diga que le responde por escrito.'))
    L.append(('Preguntas frecuentes',
              '<h1>Preguntas que le van a hacer</h1><div class="faq">%s</div>' % ''.join('<div><h3>%s</h3><p>%s</p></div>' % (e(q), e(r)) for q, r in [
                  ('¿Necesito computadora?', 'No. Todo desde el celular, en iPhone o Android.'),
                  ('¿Puedo rechazar un pedido?', 'Sí. Lo rechaza y dice por qué.'),
                  ('¿Quién pone el precio?', 'Lavandi, para lavanderías y tintorerías socias, según el servicio.'),
                  ('¿Cuántos pedidos me van a llegar?', 'No garantizamos un número de pedidos.'),
                  ('¿Qué pasa si se daña una prenda?', 'La regla quedará por escrito antes de abrir y la conocerá antes de recibir pedidos.'),
                  ('¿Firmar la carta de interés me obliga?', 'No. Solo expresa su interés en ser lavandería o tintorería fundadora.')]),
              'Estas son las dudas más probables. Si sale otra que no está aquí, no improvise una respuesta: anótela y diga '
              'que la contesta por escrito.'))
    L.append(('Invitación',
              '<h1>Sea lavandería o tintorería fundadora</h1><div class="inv"><div class="pasos-i">%s<p class="cont">%s</p></div>'
              '<div class="cif am gr"><strong>%s</strong><h2>de comisión durante %s</h2><p>En lugar del %s regular.<br>Incluye distintivo de negocio fundador.</p></div></div>' % (
                  ''.join('<div class="paso-i"><i>%d</i><p>%s</p></div>' % (n, e(t)) for n, t in enumerate([
                      'Firme la carta de interés. No lo obliga a nada.', 'Le avisamos cuando la aplicación esté por abrir en su ciudad.',
                      'Damos de alta su lavandería o tintorería, con sus servicios y horario.'], 1)),
                  contacto, e(COMISION_FUNDADORAS), e(PLAZO_FUNDADORAS), e(COMISION_REGULAR)),
              'Pida la firma de la carta de interés (pieza 5) y deje la hoja de presentación (pieza 1). Anote la visita en '
              'el libro de resultados (pieza 10). El distintivo es físico: no diga que aparece dentro de la aplicación.'))
    L.append(('Gracias',
              '<div class="azul fin"><h1>Gracias</h1><p>Usted lava como sabe.<br>Lavandi le acerca los pedidos.</p><p class="placa">%s</p></div>' % contacto,
              'Despídase dejando el contacto. Al salir, llene la hoja de visita mientras lo tiene fresco.'))
    L.append(('Lámina opcional · Para cadenas',
              '<h1>Para negocios con varias sucursales</h1>' + numerados([
                  'Empezamos con una sucursal, la que usted elija.', 'Cada sucursal aparece con su nombre y su zona.',
                  'Usted decide si suma las demás, y cuándo.']),
              'Úsela solo si visita una cadena. Con las cadenas decide el dueño o el encargado general, no el de la sucursal.'))
    L.append(('Lámina opcional · Tintorerías y planchadurías',
              '<h1>Para tintorerías y planchadurías</h1>' + numerados([
                  'Reciba pedidos de lavandería, tintorería y planchaduría, según los servicios que ofrece, con su nombre a la vista.',
                  'Quien pide sabe qué tintorería cuida su ropa.', 'Lavandi establece los precios según el servicio.']),
              'Úsela solo con tintorerías y planchadurías. Pregunte qué servicios ofrece y anótelos en la hoja de visita.'))
    return L


FUENTE = '<link href="https://fonts.googleapis.com/css2?family=Lato:wght@400;700;900&display=block" rel="stylesheet">'

CSS = """
@page { size: 1280px 720px; margin: 0; }
* { box-sizing: border-box; }
html, body { margin: 0; width: 1280px; background: #F7F4EF; }
.lam { width: 1280px; height: 720px; background: var(--hueso); color: var(--tinta); padding: 0 58px; display: flex; flex-direction: column;
  overflow: hidden; break-after: page; font: 400 22px/1.4 "Lato", sans-serif; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
.lam:last-child { break-after: auto; }
.lam p, .lam h1, .lam h2, .lam h3, .lam figure, .lam ol { margin: 0; padding: 0; }
.fr { height: 11px; margin: 0 -58px; flex: none; background: linear-gradient(90deg, #2E86AB 63.5%, #A8D5E2 63.5% 91.7%, #E8C547 91.7%); }
.lam header { height: 98px; flex: none; display: flex; justify-content: space-between; align-items: center; color: var(--agua-profundo); }
.sec { font-weight: 700; font-size: 16px; letter-spacing: .04em; text-transform: uppercase; }
.marca-l { display: grid; gap: 5px; justify-items: start; }
.marca-l span { font-size: 10.5px; line-height: 1; }
.marca-l .lockup { display: flex; align-items: flex-end; gap: 42px; height: 54px; font-size: 54px; }
.marca-l .lockup svg { height: 54px; width: auto; display: block; }
.lam main { flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 18px; padding-bottom: 16px; }
.lam footer { height: 56px; flex: none; border-top: 2px solid var(--cielo); display: flex; justify-content: space-between; align-items: center;
  font-weight: 700; font-size: 14px; color: var(--agua-profundo); }
.lam h1 { font: 900 46px/1.12 "Lato", sans-serif; letter-spacing: -.01em; text-wrap: balance; }
.lam h2 { font: 900 32px/1.15 "Lato", sans-serif; text-wrap: balance; }
.lam h3 { font: 900 25px/1.2 "Lato", sans-serif; }
.sub { font-size: 25px; }
.lam i { font: 900 26px/1 "Lato", sans-serif; width: 54px; height: 54px; border-radius: 14px; background: var(--agua-profundo); color: #fff;
  display: grid; place-items: center; flex: none; }
.lam .icono { width: 56px; height: 56px; }
.nota-p { font-size: 14px; color: var(--agua-profundo); }
.dos { flex: 1; min-height: 0; display: grid; gap: 24px; grid-template-columns: 1.12fr 1fr; }
.dos.t2 { grid-template-columns: 1.5fr 1fr 1fr; }
.dos.port { grid-template-columns: 1.85fr 1fr; }
.azul, .cielo { border-radius: 30px; padding: 42px 38px; display: flex; flex-direction: column; gap: 20px; font-size: 27px; line-height: 1.35; }
.azul { background: var(--agua-profundo); color: #fff; justify-content: space-between; }
.azul h1 { font-size: 56px; }
.azul .para { font-weight: 700; font-size: 22px; color: var(--limon); }
.azul:has(.para) h1 { font-size: 50px; }
.cielo { background: #E3F0F5; min-height: 0; }
.cielo:has(ol) { padding: 32px 38px; gap: 16px; }
.cielo ol { list-style: none; display: grid; gap: 9px; }
.cielo li { display: flex; gap: 14px; align-items: center; font-weight: 700; font-size: 23px; color: var(--agua-profundo); }
.cielo li b { width: 36px; height: 36px; border-radius: 10px; background: var(--agua-profundo); color: #fff; display: grid; place-items: center; font-size: 18px; }
.lam figure { background: #E3F0F5; border-radius: 30px; min-height: 0; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; padding: 14px; }
.lam figure img { flex: 1; min-height: 0; max-width: 100%; object-fit: contain; }
.lam figcaption { font-weight: 700; font-size: 16px; color: var(--agua-profundo); }
.tels { flex: 1; min-height: 0; display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
.cuatro { flex: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
.cuatro > div { background: #E3F0F5; border-radius: 24px; padding: 30px 28px; display: flex; gap: 24px; font: 700 31px/1.3 "Lato", sans-serif; }
.cuatro b { font-weight: 900; color: var(--agua-profundo); }
.tres { flex: 1; display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
.tres > div { background: #fff; border-radius: 24px; padding: 24px; display: flex; flex-direction: column; gap: 12px; }
.tres h3 { font-size: 28px; }
.cab { display: flex; gap: 16px; align-items: center; }
.banda { background: var(--limon); border-radius: 18px; padding: 16px 28px; font: 900 27px/1.2 "Lato", sans-serif; }
.cinco { flex: 1; display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; }
.cinco > div { background: #E3F0F5; border-radius: 24px; padding: 26px 18px; display: flex; flex-direction: column; align-items: center; gap: 22px; text-align: center; font: 700 23px/1.25 "Lato", sans-serif; }
.caja-azul { background: var(--agua-profundo); color: #fff; border-radius: 24px; padding: 24px 28px; font-size: 25px; }
.benef { flex: 1; display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; }
.benef > div { background: #E3F0F5; border-radius: 24px; padding: 22px 20px; display: flex; flex-direction: column; gap: 18px; font-size: 21px; line-height: 1.35; }
.benef > div:nth-child(even) { background: #fff; }
.benef b { font: 900 28px/1 "Lato", sans-serif; color: var(--agua-profundo); }
.benef .icono { width: 68px; height: 68px; align-self: center; margin: 8px 0; }
.benef h3 { font-size: 23px; min-height: 84px; }
.cond { flex: 1; min-height: 0; display: grid; grid-template-columns: 350px 1fr; gap: 40px; }
.cond > div:first-child { display: grid; gap: 16px; grid-template-rows: 1.25fr 1fr; }
.cif { border-radius: 24px; padding: 20px 28px; display: flex; flex-direction: column; justify-content: center; gap: 6px; font-size: 20px; line-height: 1.35; }
.cif strong { font: 900 58px/1.05 "Lato", sans-serif; }
.cif.az { background: var(--agua-profundo); color: #fff; }
.cif.az strong { color: var(--limon); }
.cif.am { background: var(--limon); }
.cif.gr { padding: 36px 40px; gap: 16px; font-size: 23px; }
.cif.gr strong { font-size: 88px; }
.lista { display: flex; flex-direction: column; justify-content: center; gap: 4px; }
.lista h3, .faq h3 { color: var(--agua-profundo); }
.lam .lista p + h3 { margin-top: 16px; }
.lam .aviso { background: #E3F0F5; border-radius: 16px; padding: 15px 24px; margin: 0; max-width: none; font-size: 22px; }
.faq { flex: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 16px 20px; }
.faq > div { background: #fff; border-radius: 22px; padding: 22px 26px; display: flex; flex-direction: column; gap: 8px; font-size: 21px; line-height: 1.35; }
.inv { flex: 1; min-height: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 40px; }
.pasos-i { display: flex; flex-direction: column; justify-content: space-between; padding: 6px 0; }
.paso-i { display: flex; gap: 20px; align-items: center; font-size: 24px; }
.cont { font: 900 25px/1.2 "Lato", sans-serif; color: var(--agua-profundo); }
.fin { flex: 1; justify-content: center; gap: 34px; padding: 50px 48px; font-weight: 700; font-size: 38px; }
.fin h1 { font-size: 104px; }
.lam .placa { background: var(--limon); color: var(--tinta); border-radius: 18px; padding: 18px 26px; font: 900 32px/1.2 "Lato", sans-serif; align-self: flex-start; }
.filas { flex: 1; display: grid; grid-template-rows: repeat(3, 1fr); gap: 20px; }
.fila { background: #E3F0F5; border-radius: 24px; padding: 0 30px; display: flex; gap: 28px; align-items: center; font: 700 31px/1.3 "Lato", sans-serif; }
.fila:nth-child(even) { background: #fff; }
.fila i { width: 70px; height: 70px; font-size: 36px; border-radius: 18px; }
"""


def con_lato(html):
    return html.replace('</head>', FUENTE + '</head>', 1) if '</head>' in html else FUENTE + html


def html_laminas(lista, titulo, desde=1, hasta=None):
    hasta = hasta or len(lista)
    return con_lato(documento(titulo, [
        '<section class="lam"><div class="fr"></div><header><div class="marca-l">%s<span>%s</span></div><span class="sec">%s</span></header>'
        '<main>%s</main><footer><span>LAVANDI / LAVANDERÍA Y TINTORERÍA</span><span>%02d / %d</span></footer></section>'
        % (lockup(), e(LEMA), e(sec), cuerpo, n, len(lista))
        for n, (sec, cuerpo, _notas) in enumerate(lista, 1) if desde <= n <= hasta], CSS))


def html_notas():
    filas = ''.join('<div class="nota-l"><span class="n">%d</span><div><h3>%s</h3><p>%s</p></div></div>' % (
        n, cuerpo.split('<h1>', 1)[1].split('</h1>', 1)[0], e(notas)) for n, (_s, cuerpo, notas) in enumerate(laminas(), 1))
    css = """body, h1, h3, p { font-family: "Lato", sans-serif !important; }
.nota-l { display: grid; grid-template-columns: 26pt 1fr; gap: 10pt; break-inside: avoid; border-bottom: 1pt solid var(--linea); padding: 7pt 0; }
.nota-l .n { font: 900 15pt/1 "Lato", sans-serif; color: var(--agua-profundo); }
.nota-l p { font-size: 10.5pt; color: var(--tinta-2); margin-top: 3pt; }
.pagina.flujo { height: auto; min-height: 11in; }"""
    return con_lato(documento('Notas para presentar Lavandi', [
        '<section class="pagina flujo"><div class="franja"></div><div class="cabeza">%s<p class="ceja">Notas para quien presenta</p></div>'
        '<h1>Cómo usar la presentación para lavanderías y tintorerías</h1><p class="entrada">Qué decir en cada lámina. La presentación se '
        'enseña desde el celular o en papel; no hace falta proyector.</p>%s</section>' % (lockup('lockup chico'), filas)], css))


def chrome(temporal, nombre, html, *args):
    ruta = os.path.join(temporal, nombre + '.html')
    with io.open(ruta, 'w', encoding='utf-8') as f:
        f.write(html)
    subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--user-data-dir=' + os.path.join(temporal, 'perfil-' + nombre),
                    '--virtual-time-budget=10000', *args, 'file:///' + ruta.replace('\\', '/')],
                   check=True, capture_output=True, timeout=240)


def generar(nombre, titulo, lista, carpeta):
    """El PDF y el PowerPoint (una imagen por lámina, con las notas del orador) de una lista de láminas."""
    from PIL import Image
    from pptx import Presentation
    from pptx.util import Inches

    total, por_tira = len(lista), 6  # Chrome corta imágenes muy altas: se toman tiras de seis láminas
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as temporal:
        tiras = [(d, min(d + por_tira - 1, total)) for d in range(1, total + 1, por_tira)]
        with ThreadPoolExecutor(4) as grupo:
            tareas = [grupo.submit(chrome, temporal, 'todas', html_laminas(lista, titulo), '--no-pdf-header-footer',
                                   '--print-to-pdf=' + os.path.join(carpeta, nombre + '.pdf'))]
            tareas += [grupo.submit(chrome, temporal, 'tira-%d' % d, html_laminas(lista, titulo, d, h), '--hide-scrollbars',
                                    '--force-device-scale-factor=1.5', '--window-size=1280,%d' % (720 * (h - d + 1)),
                                    '--screenshot=' + os.path.join(temporal, 'tira-%d.png' % d)) for d, h in tiras]
            for t in tareas:
                t.result()

        prs = Presentation()
        prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
        for d, h in tiras:
            with Image.open(os.path.join(temporal, 'tira-%d.png' % d)) as tira:
                assert tira.size == (1920, 1080 * (h - d + 1)), tira.size
                for n in range(d, h + 1):
                    png = io.BytesIO()
                    tira.crop((0, 1080 * (n - d), 1920, 1080 * (n - d + 1))).convert('RGB').save(png, 'PNG', optimize=True)
                    png.seek(0)
                    s = prs.slides.add_slide(prs.slide_layouts[6])
                    s.shapes.add_picture(png, 0, 0, width=prs.slide_width, height=prs.slide_height).name = 'Lámina %d' % n
                    s.notes_slide.notes_text_frame.text = lista[n - 1][2]
        prs.core_properties.title = titulo
        prs.core_properties.author = 'Lavandi'
        prs.save(os.path.join(carpeta, nombre + '.pptx'))
    print('PDF y PPTX', nombre, '(%d láminas)' % total)


def main():
    generar(NOMBRE, 'Lavandi para lavanderías y tintorerías', laminas(), SALIDA)
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as temporal:
        chrome(temporal, 'notas', html_notas(), '--no-pdf-header-footer',
               '--print-to-pdf=' + os.path.join(SALIDA, '12-notas-para-presentar.pdf'))
    print('PDF 12-notas-para-presentar')


if __name__ == '__main__':
    main()

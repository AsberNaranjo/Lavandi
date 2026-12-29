# -*- coding: utf-8 -*-
"""Pieza 13 del kit: una presentación para cada tipo de lavandería (de barrio, establecida, nueva, cadena y tintorería
o planchaduría).

    python herramientas/kit-de-prospeccion/presentaciones_por_tipo.py              # las cinco
    python herramientas/kit-de-prospeccion/presentaciones_por_tipo.py cadena       # solo esa

Salen en vault/cliente/kit-de-prospeccion/por-tipo/, en PDF y PowerPoint, como la pieza 12.

Lo pidió Nadir el 2026-12-04 (C-345, C-346). Cada presentación toma láminas de la presentación completa
(presentacion_lato.py, con el diseño y los textos que corrigió EL CLIENTE el 2026-12-27) y les suma una lámina con lo que a ese tipo le importa. Esa lámina y las notas del orador
salen de lo que la pieza 11 ya dice de cada tipo (GUIA_TIPOS en piezas.py) y de lo que la app hace para la lavandería
por contrato (O-14). No se promete volumen, exclusividad ni qué pasa si se daña una prenda.
"""
import os
import sys

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)

from base import ICONOS, RAIZ, e  # noqa: E402
from piezas import GUIA_TIPOS  # noqa: E402
from presentacion_lato import (COMISION_FUNDADORAS, COMISION_REGULAR, PLAZO_FUNDADORAS, generar,  # noqa: E402
                               laminas as laminas_completa, tel)

SALIDA = os.path.join(RAIZ, 'vault', 'cliente', 'kit-de-prospeccion', 'por-tipo')
GUIA = dict(GUIA_TIPOS)
NOTAS_PROPIAS = {
    15: 'Con las cadenas decide el dueño o el encargado general, no el de la sucursal. Proponga empezar con una sola.',
    16: 'Pregunte qué servicios ofrece y anótelos en la hoja de visita (pieza 6).',
}

# Índices de las láminas de la presentación completa: 1 plática, 2 qué es, 3 avance, 4 así pide, 5 así le llega,
# 6 avisa, 7 horario, 8 números, 9 su nombre, 10 lo que gana, 11 lo que cuesta, 12 preguntas, 13 fundadora,
# 14 gracias, 15 cadenas, 16 tintorerías.
TIPOS = [
    {'clave': 'de-barrio', 'tipo': 'De barrio', 'publico': 'lavanderías de barrio',
     'titulo': 'Usted lava como sabe. Lavandi le acerca pedidos con hora.',
     'texto': 'Y el cliente paga en la aplicación: usted no persigue a nadie.',
     'importa': ('Su tiempo, cobrar lo que trabaja y no pagar de más', [
         ('horario', 'Su tiempo', 'El pedido llega a su celular con la hora de recolección. Lo acepta o lo rechaza con un toque.'),
         ('cobro', 'Cobrar lo que trabaja', 'El cliente paga en la aplicación. Usted no cobra en la puerta ni anda detrás de nadie.'),
         ('pedidos', 'No pagar de más', 'Lo que cuesta estar en Lavandi es la comisión: %s para fundadoras durante %s y %s regular.'
          % (COMISION_FUNDADORAS, PLAZO_FUNDADORAS, COMISION_REGULAR))]),
     'laminas': [1, 2, 'tipo', 5, 6, 7, 10, 11, 12, 13, 14]},
    {'clave': 'establecida', 'tipo': 'Establecida', 'publico': 'lavanderías establecidas',
     'titulo': 'Cada pedido llega con hora, servicio y monto.',
     'texto': 'Y usted ve lo de la semana en su celular.',
     'importa': ('Que las máquinas no estén paradas, el orden y los números', [
         ('horario', 'Sus máquinas, en sus horas', 'Usted decide qué días y en qué horas recibe pedidos.'),
         ('pedidos', 'El orden', 'Cada pedido llega con hora, servicio y monto, y usted marca en qué va con un botón.'),
         ('cobro', 'Los números', 'Pedidos del día y de la semana, lo que ha ingresado y cómo lo califican, en su celular.')]),
     'laminas': [1, 2, 3, 'tipo', 4, 5, 6, 7, 8, 10, 11, 12, 13, 14]},
    {'clave': 'nueva', 'tipo': 'Nueva', 'publico': 'lavanderías nuevas',
     'titulo': 'Su lavandería, con su nombre, ante gente de la zona que todavía no la conoce.',
     'texto': 'Usted lava como sabe. Lavandi le acerca los pedidos.',
     'importa': ('Que la conozcan', [
         ('nombre', 'Su nombre a la vista', 'Quien pide ve qué lavandería atiende su ropa.'),
         ('pedidos', 'Sus calificaciones se ven', 'Cada pedido se califica, y las buenas calificaciones las ve quien pide.'),
         ('cobro', 'Si se suma como fundadora', 'Distintivo de negocio fundador y %s de comisión durante %s, en lugar del %s regular.'
          % (COMISION_FUNDADORAS, PLAZO_FUNDADORAS, COMISION_REGULAR))]),
     'laminas': [1, 2, 'tipo', 4, 9, 5, 7, 10, 11, 12, 13, 14]},
    {'clave': 'cadena', 'tipo': 'Cadena', 'publico': 'negocios con varias sucursales',
     'titulo': 'Empiece con una sucursal, la que usted elija.',
     'texto': 'Y usted decide si suma las demás, y cuándo.',
     'importa': ('Su marca y el control', [
         ('nombre', 'Su marca', 'Cada sucursal aparece con su nombre y su zona.'),
         ('horario', 'El control', 'Empieza con una sucursal, la que usted elija. Usted decide si suma las demás, y cuándo.'),
         ('pedidos', 'Cada sucursal, en orden', 'Cada una decide sus horarios, acepta sus pedidos y ve sus números.')]),
     'laminas': [1, 2, 15, 'tipo', 3, 5, 8, 9, 10, 11, 12, 13, 14]},
    {'clave': 'tintoreria', 'tipo': 'Tintorería o planchaduría', 'publico': 'tintorerías y planchadurías',
     'titulo': 'Su tintorería, con su nombre, recibiendo pedidos a domicilio.',
     'texto': 'Quien pide sabe que su ropa va con usted.',
     'importa': ('Las prendas y su nombre', [
         ('nombre', 'Su nombre a la vista', 'Quien pide sabe qué tintorería cuida su ropa.'),
         ('pedidos', 'Cada pedido, registrado', 'Cada pedido queda en su historial, con su estado, su monto y su calificación.'),
         ('cobro', 'Sus servicios', 'Reciba pedidos de lavandería, tintorería y planchaduría, según lo que ofrece. Lavandi establece los precios según el servicio.')]),
     'aviso': 'Qué pasa si se daña una prenda quedará por escrito antes de abrir, y usted lo conocerá antes de recibir pedidos.',
     'laminas': [1, 2, 16, 'tipo', 5, 9, 10, 11, 12, 13, 14]},
]


# Lo que la pieza 11 (GUIA_TIPOS) todavía dice con las condiciones anteriores a la corrección de EL CLIENTE. Se quita al
# actualizar la pieza 11.
GUIA['Nueva'] = dict(GUIA['Nueva'], decir=[
    GUIA['Nueva']['decir'][0],
    '“A los primeros negocios les ofrecemos esto: el distintivo de negocio fundador y %s de comisión durante %s, en lugar del %s regular.”'
    % (COMISION_FUNDADORAS, PLAZO_FUNDADORAS, COMISION_REGULAR)])
GUIA['Tintorería o planchaduría'] = dict(
    GUIA['Tintorería o planchaduría'],
    decir=['“¿Qué servicios ofrece: lavandería, tintorería, planchaduría?”', GUIA['Tintorería o planchaduría']['decir'][1]],
    evitar='Prometer que usted fija sus precios: los establece Lavandi, según el servicio. Prometer qué pasa si se daña una prenda: todavía no está por escrito.',
    entrar='En persona o con cita. En el formato de registro, anote los servicios que ofrece.')


def nota_tipo(t):
    g = GUIA[t['tipo']]
    return ('Con este tipo de negocio. Quién decide: %s Qué no decirle: %s Por dónde entrar: %s'
            % (g['decide'], g['evitar'], g['entrar']))


def lamina_tipo(t):
    titulo, items = t['importa']
    aviso = t.get('aviso') or 'No garantizamos un número de pedidos. Le prometemos lo que sí depende de nosotros.'
    cuerpo = '<h1>%s</h1><div class="tres">%s</div><div class="aviso">%s</div>' % (e(titulo), ''.join(
        '<div><div class="cab"><i>%d</i>%s</div><h3>%s</h3><p>%s</p></div>' % (n, ICONOS[ic], e(a), e(b))
        for n, (ic, a, b) in enumerate(items, 1)), e(aviso))
    return ('Para ' + t['publico'], cuerpo, 'Lo que se le dice: %s %s' % (' '.join(GUIA[t['tipo']]['decir']), nota_tipo(t)))


def portada(t):
    return ('Durango · Torreón · Matamoros',
            '<div class="dos port"><div class="azul"><p class="para">Para %s</p><h1>%s</h1><p>%s</p></div>%s</div>' % (
                e(t['publico']), e(t['titulo']), e(t['texto']), tel('portada', 'Detalle del pedido')),
            'Preséntese con su nombre y diga para qué viene: invitar al negocio a ser de los primeros en Lavandi. ' + nota_tipo(t))


def laminas(t):
    base = laminas_completa()
    salida = [portada(t)]
    for i in t['laminas']:
        if i == 'tipo':
            salida.append(lamina_tipo(t))
        else:
            seccion, cuerpo, notas = base[i]
            if i in (15, 16):  # en la presentación de su tipo, la lámina ya no es opcional
                seccion, notas = 'Para ' + t['publico'], NOTAS_PROPIAS[i]
            salida.append((seccion, cuerpo, notas))
    return salida


def main(claves):
    os.makedirs(SALIDA, exist_ok=True)
    desconocidas = set(claves) - {t['clave'] for t in TIPOS}
    if desconocidas:
        sys.exit('No existe: %s' % ', '.join(sorted(desconocidas)))
    for t in TIPOS:
        if not claves or t['clave'] in claves:
            generar('13-presentacion-' + t['clave'], 'Lavandi para ' + t['publico'], laminas(t), SALIDA)


if __name__ == '__main__':
    main(sys.argv[1:])

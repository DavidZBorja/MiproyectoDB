"""Genera hoja-de-recepcion.pdf (rellenable, tamaño carta, dos páginas). Requiere reportlab."""
import os
from reportlab.lib.colors import HexColor, white
from reportlab.lib.enums import TA_LEFT
from reportlab.lib.pagesizes import letter
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.pdfgen import canvas
from reportlab.platypus import Paragraph

AQUI = os.path.dirname(os.path.abspath(__file__))
F = '/usr/share/fonts/truetype/liberation/LiberationSans-'
pdfmetrics.registerFont(TTFont('N', F + 'Regular.ttf'))
pdfmetrics.registerFont(TTFont('B', F + 'Bold.ttf'))
pdfmetrics.registerFontFamily('N', normal='N', bold='B')
TINTA, GRIS, LINEA, AZUL = HexColor('#0F172A'), HexColor('#475569'), HexColor('#94A3B8'), HexColor('#1D4ED8')
W, H = letter
M = 42
ANCHO = W - 2 * M
c = canvas.Canvas(os.path.join(AQUI, 'hoja-de-recepcion.pdf'), pagesize=letter)
c.setTitle('Hoja de recepción de equipo · BoranOS.py')
c.setAuthor('BoranOS.py')
form = c.acroForm


def encabezado(titulo, pagina):
    c.drawImage(os.path.join(AQUI, 'logo-documento.png'), M, H - 82, 36, 41, mask='auto')
    c.setFillColor(TINTA); c.setFont('B', 15); c.drawString(M + 46, H - 56, titulo)
    c.setFillColor(GRIS); c.setFont('N', 8.5)
    c.drawString(M + 46, H - 70, 'BoranOS.py · WhatsApp 55 6435 9939 · david.lopez@boranos-py.com · boranos-py.com')
    c.drawString(M, 24, 'Lunes a viernes, 9:00 a 18:00 · Aviso de privacidad: boranos-py.com/aviso-de-privacidad')
    c.drawRightString(W - M, 24, f'Página {pagina} de 2')


def seccion(y, t):
    c.setFillColor(AZUL); c.setFont('B', 10.5); c.drawString(M, y, t)
    c.setStrokeColor(LINEA); c.setLineWidth(.6); c.line(M, y - 5, W - M, y - 5)
    return y - 17


def campo(nombre, etiqueta, x, y, w, h=17, valor='', multi=False):
    """Etiqueta arriba y recuadro debajo; y es la altura de la etiqueta."""
    c.setFillColor(GRIS); c.setFont('N', 8); c.drawString(x, y, etiqueta)
    form.textfield(name=nombre, tooltip=etiqueta, value=valor, x=x, y=y - h - 3, width=w, height=h, fontName='Helvetica', fontSize=9.5,
                   borderColor=LINEA, fillColor=white, textColor=TINTA, borderWidth=.6, forceBorder=True,
                   fieldFlags='multiline' if multi else '', maxlen=600 if multi else 100)


def fila(y, campos, h=17):
    """campos: (nombre, etiqueta, proporción[, valor])"""
    total, sep = sum(k[2] for k in campos), 8
    util, x = ANCHO - sep * (len(campos) - 1), M
    for k in campos:
        w = util * k[2] / total
        campo(k[0], k[1], x, y, w, h, k[3] if len(k) > 3 else '')
        x += w + sep
    return y - h - 17


def area(y, nombre, etiqueta, h):
    campo(nombre, etiqueta, M, y, ANCHO, h, multi=True)
    return y - h - 17


def casillas(y, grupo, etiqueta, opciones, x0=112):
    c.setFillColor(GRIS); c.setFont('N', 8); c.drawString(M, y, etiqueta)
    x = M + x0
    for i, t in enumerate(opciones):
        w = 11 + 5 + pdfmetrics.stringWidth(t, 'N', 9) + 13
        if x + w - 13 > W - M:
            x, y = M + x0, y - 17
        form.checkbox(name=f'{grupo}_{i}', tooltip=f'{etiqueta}: {t}', x=x, y=y - 2.5, size=11, buttonStyle='check', borderColor=LINEA, fillColor=white, textColor=TINTA, borderWidth=.6, forceBorder=True)
        c.setFillColor(TINTA); c.setFont('N', 9); c.drawString(x + 16, y, t)
        x += w
    return y - 18


def texto(y, t, tam=8.6):
    p = Paragraph(t, ParagraphStyle('t', fontName='N', fontSize=tam, leading=tam * 1.36, textColor=TINTA, alignment=TA_LEFT))
    _, h = p.wrap(ANCHO, 400)
    p.drawOn(c, M, y - h)
    return y - h - 4


def firmas(y, nombres):
    w = (ANCHO - 40) / 2
    for i, t in enumerate(nombres):
        x = M + i * (w + 40)
        c.setStrokeColor(TINTA); c.setLineWidth(.7); c.line(x, y, x + w, y)
        c.setFillColor(GRIS); c.setFont('N', 8); c.drawCentredString(x + w / 2, y - 11, t)


# ---------- Página 1: recepción ----------
encabezado('Hoja de recepción de equipo', 1)
y = H - 104
y = fila(y, [('folio', 'Folio', 1), ('fecha', 'Fecha y hora', 1.3), ('entrega_estimada', 'Diagnóstico estimado para', 1.3)])
y = casillas(y, 'lugar', 'Se recibe en', ['Taller', 'Domicilio del cliente', 'Punto acordado'])
y = seccion(y - 6, 'Cliente')
y = fila(y, [('cliente', 'Nombre completo', 2), ('whatsapp', 'WhatsApp', 1), ('correo', 'Correo', 1.5)])
y = seccion(y - 4, 'Equipo')
y = casillas(y, 'tipo', 'Tipo', ['Laptop', 'PC de escritorio', 'Todo en uno', 'Otro'])
y = fila(y, [('marca', 'Marca', 1), ('modelo', 'Modelo', 1.3), ('serie', 'Número de serie', 1.5), ('color', 'Color', .8)])
y = casillas(y, 'accesorios', 'Deja con el equipo', ['Cargador', 'Cable de corriente', 'Funda o mochila', 'Mouse', 'Teclado', 'Memoria USB', 'Ninguno'])
y = fila(y, [('otros_accesorios', 'Otros accesorios', 1)])
y = seccion(y - 4, 'Cómo se recibe')
y = casillas(y, 'enciende', '¿Enciende?', ['Sí', 'No', 'Enciende sin imagen', 'No se pudo probar'])
y = casillas(y, 'estado', 'Daños visibles', ['Rayones', 'Golpes', 'Pantalla rota', 'Bisagras dañadas', 'Teclas faltantes', 'Tornillos faltantes', 'Señales de líquido', 'Batería inflada', 'Ninguno'])
y = area(y, 'detalle_estado', 'Detalles del estado físico (toma fotos frente al cliente)', 34)
y = area(y, 'falla', 'Falla que reporta el cliente', 40)
y = seccion(y - 4, 'Información del equipo')
y = casillas(y, 'info', 'Archivos', ['Ya tiene respaldo', 'Conservar los archivos indicados abajo', 'No hay nada que conservar'])
y = fila(y, [('conservar', 'Archivos o programas que se deben conservar', 1)])
y = texto(y + 4, 'Si el equipo tiene contraseña, compártela en persona y cámbiala al recibirlo. No la escribas en esta hoja.', 8.2)
y = casillas(y - 10, 'revision', 'Costo de revisión', ['Taller: $100', 'Domicilio: $0 si autoriza la reparación; si no, visita de $250 a $350'])
y = fila(y, [('visita', 'Monto de la visita acordado (solo a domicilio)', 1), ('notas_rev', 'Notas', 1.6)])
print('fin p1', y)
c.setFillColor(TINTA); c.setFont('N', 8.6)
c.drawString(M, 86, 'El cliente confirma que los datos son correctos y autoriza la revisión del equipo. Ninguna reparación se hace sin su autorización.')
firmas(52, ['Nombre y firma del cliente', 'Nombre y firma de quien recibe'])
c.showPage()

# ---------- Página 2: autorización, entrega y garantía ----------
encabezado('Autorización, entrega y garantía', 2)
y = H - 104
y = fila(y, [('folio_2', 'Folio', 1), ('cliente_2', 'Cliente', 2), ('equipo_2', 'Equipo', 2)])
y = seccion(y - 4, 'Diagnóstico y costo')
y = area(y, 'diagnostico', 'Qué tiene el equipo y qué se propone', 46)
y = fila(y, [('mano_obra', 'Mano de obra ($)', 1), ('piezas', 'Piezas ($)', 1), ('total', 'Total ($)', 1), ('anticipo', 'Anticipo ($)', 1), ('listo', 'Fecha de entrega', 1.2)])
y = fila(y, [('detalle_piezas', 'Piezas: marca, modelo y precio de cada una', 1)])
y = casillas(y, 'piezas_tipo', 'Tipo de piezas', ['Nuevas', 'Usadas o reacondicionadas, con autorización del cliente'])
y = casillas(y, 'autoriza', 'El cliente', ['Autoriza la reparación', 'No autoriza; se devuelve el equipo'])
y = casillas(y, 'medio', 'Respondió por', ['Firma', 'WhatsApp', 'Correo'])
y = fila(y, [('fecha_aut', 'Fecha y hora de la respuesta', 1), ('firma_nota', 'Referencia del mensaje, si no firmó', 2)])
y = seccion(y - 4, 'Entrega')
y = area(y, 'trabajo', 'Trabajo realizado', 40)
y = fila(y, [('fecha_ent', 'Fecha de entrega', 1), ('pagado', 'Total pagado ($)', 1), ('garantia', 'Garantía (días naturales)', 1, '30')])
y = casillas(y, 'prueba', 'Al entregar', ['Se probó frente al cliente', 'Se devolvieron los accesorios', 'Se devolvieron las piezas cambiadas'])
y = seccion(y - 4, 'Condiciones')
for t in [
    '<b>1. Garantía.</b> Dura los días indicados arriba, contados desde la entrega, o el plazo mínimo que marque la ley si es mayor. Cubre la mano de obra y las piezas instaladas por la misma falla. El tiempo que el equipo esté en garantía con nosotros no cuenta dentro del plazo. Para usarla, presenta esta hoja.',
    '<b>2. Qué no cubre.</b> Fallas distintas a la reparada, golpes, líquidos o descargas eléctricas posteriores, virus o programas instalados después, y equipos abiertos por otra persona después de la entrega.',
    '<b>3. Costos.</b> Si aparece otra falla o cambia el precio, avisamos y esperamos tu autorización antes de seguir.',
    '<b>4. Información.</b> Un disco dañado puede perder datos durante la revisión; si puedes, respalda antes. Solo abrimos los archivos necesarios para el servicio y no los compartimos.',
    '<b>5. Comprobante.</b> Te entregamos el detalle de piezas, mano de obra y garantía. Esta hoja no limita los derechos que te da la ley.',
]:
    y = texto(y + 3, t, 8.3)
print('fin p2', y)
firmas(52, ['Firma del cliente: recibe su equipo a conformidad', 'Nombre y firma de quien entrega'])
c.save()

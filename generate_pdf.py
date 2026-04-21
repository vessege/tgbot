#!/usr/bin/env python3
"""
Filmlar ro'yxatini PDF ga aylantirish
Ishlatish: python3 generate_pdf.py <db_host> <db_port> <db_name> <db_user> <db_pass> <output.pdf>
"""

import sys
import os
import mysql.connector
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.units import cm
from reportlab.lib import colors
from reportlab.platypus import (
    SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, HRFlowable
)
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from datetime import datetime

def get_films(host, port, dbname, user, password):
    conn = mysql.connector.connect(
        host=host, port=int(port), database=dbname,
        user=user, password=password, charset='utf8mb4'
    )
    cursor = conn.cursor(dictionary=True)
    cursor.execute("""
        SELECT f.id, f.name, f.genre, f.views,
               COUNT(DISTINCT s.id) as season_count,
               COUNT(e.id) as episode_count
        FROM films f
        LEFT JOIN seasons s ON s.film_id = f.id
        LEFT JOIN episodes e ON e.season_id = s.id
        GROUP BY f.id
        ORDER BY f.name
    """)
    films = cursor.fetchall()
    cursor.close()
    conn.close()
    return films

def generate_pdf(films, output_path):
    doc = SimpleDocTemplate(
        output_path,
        pagesize=A4,
        rightMargin=2*cm,
        leftMargin=2*cm,
        topMargin=2*cm,
        bottomMargin=2*cm,
    )

    styles = getSampleStyleSheet()

    # Sarlavha uslubi
    title_style = ParagraphStyle(
        'CustomTitle',
        parent=styles['Title'],
        fontSize=18,
        spaceAfter=6,
        textColor=colors.HexColor('#1a1a2e'),
        alignment=1,
    )

    # Subtitle
    sub_style = ParagraphStyle(
        'SubTitle',
        parent=styles['Normal'],
        fontSize=10,
        textColor=colors.HexColor('#666666'),
        alignment=1,
        spaceAfter=16,
    )

    # Jadval sarlavha
    header_style = ParagraphStyle(
        'Header',
        parent=styles['Normal'],
        fontSize=9,
        textColor=colors.white,
        fontName='Helvetica-Bold',
    )

    # Jadval qatori
    cell_style = ParagraphStyle(
        'Cell',
        parent=styles['Normal'],
        fontSize=9,
        textColor=colors.HexColor('#1a1a1a'),
    )

    story = []

    # Sarlavha
    story.append(Paragraph("Animalar Ro'yxati", title_style))
    story.append(Paragraph(
        f"Jami: {len(films)} ta | Sana: {datetime.now().strftime('%d.%m.%Y %H:%M')}",
        sub_style
    ))
    story.append(HRFlowable(width="100%", thickness=2, color=colors.HexColor('#6c63ff')))
    story.append(Spacer(1, 12))

    if not films:
        story.append(Paragraph("Hozircha animalar yo'q.", styles['Normal']))
    else:
        # Jadval sarlavhalari
        headers = ['#', 'Anime nomi', 'Janr', 'Qismlar', 'Ko\'rishlar']
        header_row = [Paragraph(f'<b>{h}</b>', header_style) for h in headers]

        # Jadval qatorlari
        rows = [header_row]
        for i, film in enumerate(films, 1):
            name    = (film['name'] or '')[:45]
            genre   = (film['genre'] or '-')[:25]
            eps     = str(film['episode_count'] or 0)
            views   = str(film['views'] or 0)

            row = [
                Paragraph(str(i), cell_style),
                Paragraph(name, cell_style),
                Paragraph(genre, cell_style),
                Paragraph(eps, cell_style),
                Paragraph(views, cell_style),
            ]
            rows.append(row)

        # Jadval kengliklari
        col_widths = [1*cm, 7.5*cm, 4*cm, 2*cm, 2.5*cm]

        table = Table(rows, colWidths=col_widths, repeatRows=1)
        table.setStyle(TableStyle([
            # Sarlavha
            ('BACKGROUND',  (0, 0), (-1, 0), colors.HexColor('#6c63ff')),
            ('TEXTCOLOR',   (0, 0), (-1, 0), colors.white),
            ('FONTNAME',    (0, 0), (-1, 0), 'Helvetica-Bold'),
            ('FONTSIZE',    (0, 0), (-1, 0), 9),
            ('BOTTOMPADDING', (0, 0), (-1, 0), 8),
            ('TOPPADDING',  (0, 0), (-1, 0), 8),

            # Qatorlar
            ('FONTSIZE',    (0, 1), (-1, -1), 9),
            ('TOPPADDING',  (0, 1), (-1, -1), 5),
            ('BOTTOMPADDING', (0, 1), (-1, -1), 5),
            ('LEFTPADDING', (0, 0), (-1, -1), 6),
            ('RIGHTPADDING', (0, 0), (-1, -1), 6),

            # Alternating rows
            ('ROWBACKGROUNDS', (0, 1), (-1, -1),
             [colors.HexColor('#f8f8ff'), colors.HexColor('#ededff')]),

            # Chegara
            ('GRID',        (0, 0), (-1, -1), 0.5, colors.HexColor('#cccccc')),
            ('BOX',         (0, 0), (-1, -1), 1, colors.HexColor('#6c63ff')),

            # Vertikal tekislash
            ('VALIGN',      (0, 0), (-1, -1), 'MIDDLE'),
        ]))

        story.append(table)

    # Footer
    story.append(Spacer(1, 20))
    story.append(HRFlowable(width="100%", thickness=1, color=colors.HexColor('#cccccc')))
    story.append(Spacer(1, 6))
    story.append(Paragraph(
        "Bot tomonidan avtomatik yaratildi",
        ParagraphStyle('Footer', parent=styles['Normal'],
                       fontSize=8, textColor=colors.grey, alignment=1)
    ))

    doc.build(story)
    print(f"PDF yaratildi: {output_path} ({len(films)} ta film)")

if __name__ == '__main__':
    if len(sys.argv) < 7:
        print("Foydalanish: python3 generate_pdf.py host port dbname user pass output.pdf")
        sys.exit(1)

    host, port, dbname, user, password, output = sys.argv[1:7]

    try:
        films = get_films(host, port, dbname, user, password)
        generate_pdf(films, output)
    except Exception as e:
        print(f"Xato: {e}", file=sys.stderr)
        sys.exit(1)

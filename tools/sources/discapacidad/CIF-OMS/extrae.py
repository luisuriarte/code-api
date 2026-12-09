import re
import csv
import pypdf

PDF_PATH = "e74e4-cif_2001.pdf"

CHAP_TITLES = {
    "b": {
        1: "Funciones mentales",
        2: "Funciones sensoriales y dolor",
        3: "Funciones de la voz y el habla",
        4: "Funciones de los sistemas cardiovascular, hematológico, inmunológico y respiratorio",
        5: "Funciones de los sistemas digestivo, metabólico y endocrino",
        6: "Funciones genitourinarias y reproductoras",
        7: "Funciones neuromusculoesqueléticas y relacionadas con el movimiento",
        8: "Funciones de la piel y estructuras relacionadas",
    },
    "s": {
        1: "Estructuras del sistema nervioso",
        2: "El ojo, el oído y estructuras relacionadas",
        3: "Estructuras involucradas en la voz y el habla",
        4: "Estructuras de los sistemas cardiovascular, inmunológico y respiratorio",
        5: "Estructuras relacionadas con los sistemas digestivo, metabólico y endocrino",
        6: "Estructuras relacionadas con el sistema genitourinario y el sistema reproductor",
        7: "Estructuras relacionadas con el movimiento",
        8: "Piel y estructuras relacionadas",
    },
    "d": {
        1: "Aprendizaje y aplicación del conocimiento",
        2: "Tareas y demandas generales",
        3: "Comunicación",
        4: "Movilidad",
        5: "Autocuidado",
        6: "Vida doméstica",
        7: "Interacciones y relaciones interpersonales",
        8: "Áreas principales de la vida",
        9: "Vida comunitaria, social y cívica",
    },
    "e": {
        1: "Productos y tecnología",
        2: "Entorno natural y cambios en el entorno derivados de la actividad humana",
        3: "Apoyo y relaciones",
        4: "Actitudes",
        5: "Servicios, sistemas y políticas",
    },
}

# Índices de página (0-based) en el PDF para la sección detallada
COMP_RANGES = {
    "b": (55, 116, "cif_funciones_corporales.csv"),
    "s": (119, 135, "cif_estructuras_corporales.csv"),
    "d": (138, 187, "cif_actividades_participacion.csv"),
    "e": (190, 227, "cif_factores_ambientales.csv"),
}

# Correcciones puntuales de errores tipográficos en el PDF original de la OMS
OCR_FIXES = {
    "s7301": ("s7301", "Estructura del antebrazo"),  # En pág. 126 falta el código antes del título
}

def clean_page(text):
    lines = text.splitlines()
    out = []
    for i, line in enumerate(lines):
        s = line.strip()
        if i in (0, 1) and ("CIF" in s or re.match(r"^\d{1,3}$", s)):
            continue
        if s == "CIF" or (re.match(r"^\d{1,3}$", s) and i == len(lines) - 1):
            continue
        out.append(line)
    return "\n".join(out)

def normalize_block(txt, comp):
    # Unir palabras cortadas con guion al final de línea
    txt = re.sub(r"([a-záéíóúñü])-\s*\n\s*([a-záéíóúñü])", r"\1\2", txt, flags=re.I)
    # Normalizar encabezados de capítulo (ej. Capítulo 7 en Estructuras)
    txt = re.sub(r"(?m)^\s*Capítulo\s*(\d+)\s*$", r"\n@@CAPITULO_\1@@\n", txt)
    if comp == "s":
        txt = re.sub(r"(?m)^\s*\$(\d{3})\b", r"s\1", txt)
        txt = re.sub(r"(?m)^\s*(\d{3,5})(?=\s+[A-ZÁÉÍÓÚÑ])", r"s\1", txt)
        # Insertar código s7301 faltante en el PDF original antes de "Estructura del antebrazo"
        txt = re.sub(r"(?m)^\s*(Estructura del antebrazo)\s*$", r"s7301 \1", txt)
    # Eliminar espacios internos dentro de códigos al inicio de línea (ej. "b1 10" -> "b110")
    txt = re.sub(
        r"(?m)^\s*([bsde])\s*(\d)\s*(\d)\s*(\d)(\s*\d)?(\s*\d)?(?=\s)",
        lambda m: m.group(1) + m.group(2) + m.group(3) + m.group(4)
        + (m.group(5).strip() if m.group(5) else "")
        + (m.group(6).strip() if m.group(6) else ""),
        txt,
    )
    return txt

def parse_entry(code, body, chap_num):
    lines = [l.strip() for l in body.strip().splitlines() if l.strip()]
    # Filtrar encabezados de bloque intermedios (ej. "Funciones mentales globales (b110-b139)")
    lines = [l for l in lines if not re.search(r"\([bsde]\d{3}\s*-\s*[bsde]?\d{3}\)\s*$", l)]

    if not lines:
        return "", "", "", ""

    # El título ocupa la primera línea (y eventualmente una segunda si no empieza con verbo/artículo de definición)
    title = lines[0]
    rest_lines = lines[1:]

    # Códigos residuales (.8 / .9) suelen tener títulos de 2 líneas y sin descripción
    if code.endswith(("8", "9")) and rest_lines:
        if any(k in rest_lines[0].lower() for k in ("especificad", "no especificad")):
            title = f"{title} {rest_lines[0]}"
            rest_lines = rest_lines[1:]

    rest_text = " ".join(rest_lines)
    rest_text = re.sub(r"\s+", " ", rest_text).strip()

    desc, inc, exc = rest_text, "", ""
    if "Excluye:" in desc:
        desc, exc = desc.split("Excluye:", 1)
    if "Incluye:" in desc:
        desc, inc = desc.split("Incluye:", 1)

    return title.strip(), desc.strip(), inc.strip(), exc.strip()

def get_parent_and_level(code):
    n = len(code)
    if n == 2:
        return 1, ""
    if n == 4:
        return 2, code[:2]
    if n == 5:
        return 3, code[:4]
    if n == 6:
        return 4, code[:5]
    return 0, ""

def main():
    reader = pypdf.PdfReader(PDF_PATH)

    for comp, (p_start, p_end, out_csv) in COMP_RANGES.items():
        raw = "\n".join(clean_page(reader.pages[p].extract_text()) for p in range(p_start, p_end + 1))
        norm = normalize_block(raw, comp)

        rows = []
        # Insertar nodos de Nivel 1 (Capítulos)
        for chap_num, chap_title in CHAP_TITLES[comp].items():
            rows.append({
                "codigo": f"{comp}{chap_num}",
                "nivel": 1,
                "codigo_padre": "",
                "capitulo": chap_num,
                "titulo": chap_title,
                "descripcion": "",
                "incluye": "",
                "excluye": "",
            })

        # Extraer códigos de Nivel 2, 3 y 4
        pattern = re.compile(
            rf"(?m)^\s*({comp}\d{{3,5}})\s+(.+?)(?=\n\s*(?:{comp}\d{{3,5}}\s+|@@CAPITULO_|\Z))",
            re.S,
        )
        seen_b5401 = False
        for m in pattern.finditer(norm):
            code = m.group(1)
            body = m.group(2)

            # Corregir duplicado tipográfico b5401 en Balance hídrico (pág. 97 -> b54501)
            if code == "b5401":
                if seen_b5401:
                    code = "b54501"
                seen_b5401 = True

            chap_num = int(code[1])
            level, parent = get_parent_and_level(code)
            title, desc, inc, exc = parse_entry(code, body, chap_num)

            rows.append({
                "codigo": code,
                "nivel": level,
                "codigo_padre": parent,
                "capitulo": chap_num,
                "titulo": title,
                "descripcion": desc,
                "incluye": inc,
                "excluye": exc,
            })

        # Ordenar jerárquicamente por código
        rows.sort(key=lambda r: r["codigo"])

        with open(out_csv, "w", newline="", encoding="utf-8-sig") as f:
            writer = csv.DictWriter(
                f,
                fieldnames=["codigo", "nivel", "codigo_padre", "capitulo", "titulo", "descripcion", "incluye", "excluye"],
                delimiter=";",
            )
            writer.writeheader()
            writer.writerows(rows)

        print(f"Generado {out_csv}: {len(rows)} registros.")

if __name__ == "__main__":
    main()
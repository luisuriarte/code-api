# Informe de extracción OCR — disp648.pdf

## Resultado técnico

- Páginas procesadas: 37 de 37.
- OCR: Tesseract, español e inglés.
- Resolución general: 150 dpi; páginas 5–9 reprocesadas a 220 dpi para mejorar las tablas de calibración.
- Menciones CIF candidatas: 277; códigos candidatos distintos: 182.
- Menciones CIE-10 candidatas en páginas 21–24: 70.

**Estas cifras no representan cantidades de códigos oficiales.** Son resultados del reconocimiento automático y pueden incluir falsos positivos, duplicados, códigos mal reconocidos o fragmentos incompletos. Deben cotejarse contra las páginas escaneadas.

## Estructura del documento observada

| Páginas PDF | Contenido |
|---|---|
| 1–4 | Funciones corporales, métodos de evaluación y calificadores generales |
| 5–9 | Cuadros de calibración de calificadores para funciones corporales |
| 10 | Estructuras corporales y calificadores estructurales; se identifica s110 |
| 11–14 | Categorías de actividad y participación por grupo etario |
| 15 | Calificadores de desempeño/capacidad y conceptos de apoyo y entorno |
| 16–17 | Factores ambientales |
| 18–20 | Criterios de certificación CUD y requisitos documentales |
| 21–24 | Condiciones de salud con referencias CIE-10 |
| 25–31 | Formularios de evaluación |
| 32–33 | Bibliografía |
| 34–37 | Glosario y disposiciones complementarias |

## Hallazgos de modelado

1. El PDF no es la CIF completa: selecciona categorías pertinentes a la normativa argentina de certificación de personas con discapacidad con deficiencia intelectual y mental.
2. Los calificadores de funciones corporales, estructuras corporales y actividad/participación tienen escalas y semánticas diferenciadas. No deben aplanarse en un único catálogo de valores.
3. Las categorías de actividad y participación se presentan por grupos etarios; la selección y los subniveles deben conservar su aplicabilidad por edad.
4. Los criterios de las páginas 18–20 son reglas administrativas del documento, distintas de las categorías CIF. Deben almacenarse como contenido normativo versionado, no como códigos CIF.
5. Los códigos CIE-10 de las páginas 21–24 describen condiciones de salud; deben permanecer en un conjunto separado y relacionarse, no mezclarse, con las categorías CIF.
6. El documento incorpora formularios, bibliografía y glosario, que también conviene preservar como material fuente.

## Próxima etapa recomendada

Revisión visual asistida de los códigos y las tablas, empezando por: (a) páginas 1–4 y 5–9 para funciones corporales/calibración; (b) página 10 para estructuras; (c) páginas 11–14 para actividad y participación; (d) páginas 16–17 para factores ambientales; y (e) páginas 18–20 para criterios administrativos. Solo después de la validación se construirá el catálogo normalizado y la importación SQL.

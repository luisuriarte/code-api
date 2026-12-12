<?php

declare(strict_types=1);

use OrigenSalud\Web\I18n;

/**
 * Texto legal autoritativo en español. Las versiones en otros idiomas muestran
 * el mismo documento con un aviso de prevalencia del español.
 *
 * @var string $locale
 * @var callable $t
 */
$isSpanish = in_array($locale, ['es', 'es-AR'], true);
$spanishNotice = $isSpanish ? '' : $t('legal.terms.spanish_notice');

$termsSections = [
    [
        'title' => '1. Identificación del titular',
        'blocks' => [
            ['type' => 'p', 'text' => 'Origen Salud es una plataforma tecnológica desarrollada y administrada por Luis Angel Uriarte, Analista de Sistemas, titular persona física.'],
            ['type' => 'dl', 'items' => [
                ['label' => 'Domicilio', 'value' => 'Gral. J. J. de Urquiza 4255, S3002EKO, Santa Fe, Santa Fe, Argentina.'],
                ['label' => 'Correo electrónico', 'value' => 'luis.uriarte@origen.ar', 'href' => 'mailto:luis.uriarte@origen.ar'],
                ['label' => 'Sitio web', 'value' => 'https://med.origen.ar/', 'href' => 'https://med.origen.ar/'],
            ]],
            ['type' => 'p', 'text' => 'En adelante, se denominará al titular como «Origen Salud» o «el titular», según corresponda.'],
        ],
    ],
    [
        'title' => '2. Objeto',
        'blocks' => [
            ['type' => 'p', 'text' => 'Estos Términos y Condiciones regulan el acceso y utilización de Origen Salud, incluyendo sus sitios web, catálogos sanitarios, nomencladores, terminologías, herramientas de consulta, servicios de integración y API.'],
            ['type' => 'p', 'text' => 'Origen Salud tiene como finalidad proporcionar infraestructura tecnológica y recursos de información estructurada para el ámbito sanitario, administrativo, académico y de gestión de la salud.'],
        ],
    ],
    [
        'title' => '3. Servicios ofrecidos',
        'blocks' => [
            ['type' => 'p', 'text' => 'La plataforma puede proporcionar, entre otros:'],
            ['type' => 'ul', 'items' => [
                'Consulta de catálogos y nomencladores sanitarios.',
                'Acceso a códigos de prácticas, diagnósticos y procedimientos.',
                'Consulta de terminologías y clasificaciones clínicas.',
                'Acceso a servicios mediante API.',
                'Herramientas de integración para aplicaciones y sistemas externos.',
                'Servicios comerciales, planes y modalidades de suscripción.',
                'Documentación técnica y recursos para desarrolladores.',
            ]],
            ['type' => 'p', 'text' => 'La disponibilidad de cada servicio dependerá de su publicación, versión, modalidad de acceso y condiciones comerciales correspondientes.'],
        ],
    ],
    [
        'title' => '4. Registro y cuentas de usuario',
        'blocks' => [
            ['type' => 'p', 'text' => 'Algunas funcionalidades requieren crear una cuenta.'],
            ['type' => 'p', 'text' => 'El usuario se compromete a proporcionar información veraz, mantenerla actualizada y proteger sus credenciales de acceso.'],
            ['type' => 'p', 'text' => 'Cada usuario es responsable de las actividades realizadas mediante su cuenta, salvo que exista evidencia de acceso no autorizado o una circunstancia atribuible al titular de la plataforma.'],
            ['type' => 'p', 'text' => 'El titular podrá suspender o restringir cuentas cuando detecte usos abusivos, fraudulentos o contrarios a estos términos.'],
        ],
    ],
    [
        'title' => '5. Uso de las API',
        'blocks' => [
            ['type' => 'p', 'text' => 'El acceso a las API de Origen Salud podrá estar sujeto a:'],
            ['type' => 'ul', 'items' => [
                'Registro y autenticación.',
                'Emisión de claves de acceso (API keys).',
                'Permisos y niveles de autorización.',
                'Límites de solicitudes y consumo.',
                'Planes comerciales y condiciones de contratación.',
                'Restricciones técnicas y políticas de utilización.',
            ]],
            ['type' => 'p', 'text' => 'Las credenciales son personales o institucionales según la modalidad contratada y no deberán compartirse ni exponerse públicamente.'],
            ['type' => 'p', 'text' => 'Se prohíbe intentar eludir mecanismos de autenticación, límites de consumo, controles de seguridad o restricciones de acceso.'],
        ],
    ],
    [
        'title' => '6. Uso permitido y usos prohibidos',
        'blocks' => [
            ['type' => 'p', 'text' => 'El usuario podrá utilizar los recursos de Origen Salud para los fines permitidos por la licencia o modalidad de acceso correspondiente.'],
            ['type' => 'p', 'text' => 'Queda prohibido:'],
            ['type' => 'ul', 'items' => [
                'Utilizar la plataforma para actividades ilegales.',
                'Alterar, interferir o comprometer su funcionamiento.',
                'Intentar acceder a información o recursos sin autorización.',
                'Realizar ingeniería inversa destinada a vulnerar mecanismos de seguridad.',
                'Revender o redistribuir servicios sin autorización cuando ello esté restringido por las condiciones de uso.',
                'Utilizar los servicios para transmitir información personal o sanitaria de terceros sin contar con una base jurídica y las autorizaciones necesarias.',
            ]],
        ],
    ],
    [
        'title' => '7. Información sanitaria y alcance de los servicios',
        'blocks' => [
            ['type' => 'p', 'text' => 'Los catálogos, nomencladores y terminologías publicados por Origen Salud constituyen recursos de información estructurada.'],
            ['type' => 'p', 'text' => 'Su disponibilidad no implica que Origen Salud preste servicios médicos, diagnósticos, tratamientos ni atención sanitaria.'],
            ['type' => 'p', 'text' => 'La información publicada no sustituye el criterio profesional ni las disposiciones de las autoridades sanitarias competentes.'],
            ['type' => 'p', 'text' => 'El usuario deberá verificar la vigencia, aplicabilidad y adecuación de los códigos y referencias antes de utilizarlos en procesos clínicos, administrativos o de facturación.'],
            ['type' => 'p', 'text' => 'La utilización de códigos o terminologías no implica por sí misma reconocimiento, autorización o cobertura por parte de organismos financiadores, aseguradores o autoridades sanitarias.'],
        ],
    ],
    [
        'title' => '8. Propiedad intelectual y licencias',
        'blocks' => [
            ['type' => 'p', 'text' => 'El diseño, estructura, software, documentación, interfaces y desarrollos propios de Origen Salud están protegidos por las normas aplicables de propiedad intelectual.'],
            ['type' => 'p', 'text' => 'Los catálogos y terminologías de terceros conservan sus respectivas titularidades y licencias.'],
            ['type' => 'p', 'text' => 'La utilización de contenidos provenientes de organismos, instituciones o estándares externos estará sujeta a las condiciones de sus respectivos titulares.'],
            ['type' => 'p', 'text' => 'El acceso a un catálogo no implica necesariamente autorización para reproducirlo, comercializarlo o redistribuirlo.'],
        ],
    ],
    [
        'title' => '9. Servicios comerciales y facturación',
        'blocks' => [
            ['type' => 'p', 'text' => 'Los servicios pagos, planes, suscripciones y modalidades de acceso podrán tener precios, períodos de vigencia, límites y condiciones específicas.'],
            ['type' => 'p', 'text' => 'Los importes, monedas, impuestos y condiciones de facturación serán informados antes de la contratación.'],
            ['type' => 'p', 'text' => 'La gestión administrativa y comercial podrá realizarse mediante plataformas de terceros, incluyendo Invoice Ninja.'],
            ['type' => 'p', 'text' => 'La contratación de un servicio estará sujeta a las condiciones particulares comunicadas al usuario al momento de adquirirlo.'],
        ],
    ],
    [
        'title' => '10. Disponibilidad y mantenimiento',
        'blocks' => [
            ['type' => 'p', 'text' => 'Origen Salud procurará mantener disponibles sus servicios, pero no garantiza disponibilidad ininterrumpida.'],
            ['type' => 'p', 'text' => 'Podrán producirse interrupciones por:'],
            ['type' => 'ul', 'items' => [
                'Mantenimiento programado.',
                'Actualizaciones de software.',
                'Problemas de infraestructura.',
                'Fallas de proveedores externos.',
                'Incidentes de seguridad.',
                'Circunstancias ajenas al control razonable del titular.',
            ]],
            ['type' => 'p', 'text' => 'Cuando sea posible, se procurará informar previamente las interrupciones programadas.'],
        ],
    ],
    [
        'title' => '11. Limitación de responsabilidad',
        'blocks' => [
            ['type' => 'p', 'text' => 'El titular no será responsable por daños derivados de:'],
            ['type' => 'ul', 'items' => [
                'Utilización incorrecta de los servicios.',
                'Decisiones clínicas o administrativas adoptadas exclusivamente sobre la base de información publicada.',
                'Errores u omisiones provenientes de fuentes externas.',
                'Interrupciones atribuibles a proveedores de infraestructura o servicios de terceros.',
                'Uso indebido de credenciales por parte del usuario.',
            ]],
            ['type' => 'p', 'text' => 'Esta disposición no excluye las responsabilidades que legalmente no puedan limitarse, ni los derechos irrenunciables de los usuarios y consumidores.'],
        ],
    ],
    [
        'title' => '12. Privacidad y protección de datos',
        'blocks' => [
            ['type' => 'p', 'text' => 'El tratamiento de datos personales se encuentra regulado por la Política de Privacidad de Origen Salud.'],
            ['type' => 'p', 'text' => 'El usuario declara conocer que determinados datos pueden ser tratados para administrar cuentas, autenticar accesos, prestar servicios, gestionar consumos y atender solicitudes.'],
            ['type' => 'p', 'text' => 'La Política de Privacidad forma parte del marco documental de utilización de la plataforma.'],
        ],
    ],
    [
        'title' => '13. Suspensión y cancelación',
        'blocks' => [
            ['type' => 'p', 'text' => 'El titular podrá suspender o cancelar el acceso cuando exista incumplimiento de estos términos, utilización fraudulenta, riesgo de seguridad o requerimiento legal.'],
            ['type' => 'p', 'text' => 'El usuario podrá solicitar la cancelación de su cuenta mediante los canales de contacto disponibles.'],
            ['type' => 'p', 'text' => 'La cancelación no elimina automáticamente los registros que deban conservarse por obligaciones legales, contractuales o de seguridad.'],
        ],
    ],
    [
        'title' => '14. Modificaciones',
        'blocks' => [
            ['type' => 'p', 'text' => 'El titular podrá actualizar estos términos cuando existan modificaciones técnicas, comerciales, operativas o normativas.'],
            ['type' => 'p', 'text' => 'Las versiones actualizadas serán publicadas en el sitio web, indicando su fecha de vigencia.'],
            ['type' => 'p', 'text' => 'Cuando los cambios afecten sustancialmente las condiciones de contratación, se procurará informar a los usuarios afectados.'],
        ],
    ],
    [
        'title' => '15. Legislación aplicable y jurisdicción',
        'blocks' => [
            ['type' => 'p', 'text' => 'Estos términos se interpretarán conforme a las leyes de la República Argentina.'],
            ['type' => 'p', 'text' => 'En las relaciones de consumo se respetarán las normas imperativas de protección al consumidor y las reglas de competencia que correspondan.'],
            ['type' => 'p', 'text' => 'En los demás casos, serán competentes los tribunales que resulten legalmente aplicables.'],
        ],
    ],
    [
        'title' => '16. Contacto',
        'blocks' => [
            ['type' => 'p', 'text' => 'Para consultas relacionadas con estos Términos y Condiciones:'],
            ['type' => 'dl', 'items' => [
                ['label' => 'Titular', 'value' => 'Luis Angel Uriarte — Origen Salud'],
                ['label' => 'Correo electrónico', 'value' => 'luis.uriarte@origen.ar', 'href' => 'mailto:luis.uriarte@origen.ar'],
                ['label' => 'Domicilio', 'value' => 'Gral. J. J. de Urquiza 4255, S3002EKO, Santa Fe, Argentina.'],
            ]],
        ],
    ],
];
?>
<section class="section relative overflow-hidden">
    <img src="/assets/logos/salud-bienestar.svg" alt="" aria-hidden="true" decoding="async"
         style="opacity: 0.05; width: 20rem; height: 20rem; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 0;"
         class="pointer-events-none absolute hidden select-none object-contain sm:block">
    <div class="container narrow" style="position: relative; z-index: 1;">
        <nav class="breadcrumb" aria-label="<?= e($t('legal.breadcrumb_label')) ?>">
            <ol>
                <li><a href="<?= e(I18n::localizedPath($locale, '/')) ?>"><?= e($t('nav.home')) ?></a></li>
                <li aria-current="page"><?= e($t('legal.terms.title')) ?></li>
            </ol>
        </nav>

        <header class="mt-6">
            <span class="eyebrow"><?= e($t('footer.legal')) ?></span>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-ink sm:text-4xl"><?= e($t('legal.terms.title')) ?></h1>
            <p class="lead mt-3"><?= e($t('legal.terms.lead')) ?></p>
            <dl class="mt-5 flex flex-wrap gap-x-8 gap-y-2 text-sm text-muted">
                <div class="flex gap-2">
                    <dt class="font-semibold text-ink-soft"><?= e($t('legal.terms.effective_label')) ?>:</dt>
                    <dd><?= e($t('legal.terms.effective_date')) ?></dd>
                </div>
            </dl>
        </header>

        <?php if ($spanishNotice !== ''): ?>
            <div class="alert-box mt-6"><p><?= e($spanishNotice) ?></p></div>
        <?php endif; ?>

        <?php $legalSections = $termsSections; require __DIR__ . '/sections.php'; ?>

        <footer class="mt-10 rounded-2xl border border-line bg-paper p-5 text-sm leading-relaxed text-muted">
            <p>
                <?= e($t('legal.contact_label')) ?>:
                <a class="font-semibold text-teal-dark underline underline-offset-4"
                   href="mailto:<?= e($t('legal.terms.contact_email')) ?>"><?= e($t('legal.terms.contact_email')) ?></a>
            </p>
            <p class="mt-3">
                <a class="underline underline-offset-4" href="<?= e(I18n::localizedPath($locale, '/privacidad')) ?>"><?= e($t('footer.legal_privacy')) ?></a>
            </p>
            <p class="mt-3">© Origen Salud — Luis Angel Uriarte.</p>
        </footer>
    </div>
</section>

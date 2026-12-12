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
$spanishNotice = $isSpanish ? '' : $t('legal.privacy.spanish_notice');

$privacySections = [
    [
        'title' => '1. Responsable del tratamiento',
        'blocks' => [
            ['type' => 'p', 'text' => 'El responsable de la administración de Origen Salud es:'],
            ['type' => 'rich', 'parts' => [
                ['text' => 'Luis Angel Uriarte', 'strong' => true],
                ['text' => ', Analista de Sistemas, titular persona física de la plataforma Origen Salud.'],
            ]],
            ['type' => 'dl', 'items' => [
                ['label' => 'Domicilio', 'value' => 'Gral. J. J. de Urquiza 4255, S3002EKO, Santa Fe, Santa Fe, Argentina.'],
                ['label' => 'Correo electrónico', 'value' => 'luis.uriarte@origen.ar', 'href' => 'mailto:luis.uriarte@origen.ar'],
                ['label' => 'Sitio web', 'value' => 'https://med.origen.ar/', 'href' => 'https://med.origen.ar/'],
            ]],
            ['type' => 'p', 'text' => 'Esta Política de Privacidad describe cómo se recopilan, utilizan, almacenan y protegen los datos personales relacionados con el uso de Origen Salud.'],
        ],
    ],
    [
        'title' => '2. Marco normativo',
        'blocks' => [
            ['type' => 'p', 'text' => 'El tratamiento de datos personales se realizará conforme a la legislación argentina aplicable, especialmente:'],
            ['type' => 'ul', 'items' => [
                'Ley 25.326 de Protección de los Datos Personales.',
                'Decreto Reglamentario 1558/2001.',
                'Normativa y disposiciones aplicables de la Agencia de Acceso a la Información Pública (AAIP).',
            ]],
        ],
    ],
    [
        'title' => '3. Información que podemos recopilar',
        'blocks' => [
            ['type' => 'p', 'text' => 'Dependiendo de las funcionalidades utilizadas, Origen Salud podrá recopilar las siguientes categorías de información:'],
            ['type' => 'subheading', 'text' => '3.1. Datos de identificación'],
            ['type' => 'ul', 'items' => [
                'Nombre y apellido.',
                'Dirección de correo electrónico.',
                'Identificación de usuario.',
                'Datos de contacto.',
                'Organización o institución a la que pertenece.',
            ]],
            ['type' => 'subheading', 'text' => '3.2. Datos de cuenta y autenticación'],
            ['type' => 'ul', 'items' => [
                'Identificadores de cuenta.',
                'Credenciales almacenadas mediante mecanismos de protección.',
                'API keys y referencias de autenticación.',
                'Roles y permisos.',
                'Historial de accesos y modificaciones relevantes.',
            ]],
            ['type' => 'subheading', 'text' => '3.3. Datos técnicos'],
            ['type' => 'ul', 'items' => [
                'Dirección IP.',
                'Tipo de navegador.',
                'Sistema operativo.',
                'Fecha y hora de acceso.',
                'Registros de actividad.',
                'Información de errores y eventos de seguridad.',
            ]],
            ['type' => 'subheading', 'text' => '3.4. Datos de utilización de servicios'],
            ['type' => 'ul', 'items' => [
                'Solicitudes realizadas a las API.',
                'Catálogos y recursos consultados.',
                'Consumo de servicios.',
                'Límites y estadísticas de utilización.',
                'Información técnica necesaria para auditoría y facturación.',
            ]],
            ['type' => 'subheading', 'text' => '3.5. Información comercial y administrativa'],
            ['type' => 'ul', 'items' => [
                'Datos de clientes y organizaciones.',
                'Planes y servicios contratados.',
                'Historial de solicitudes comerciales.',
                'Información de facturación y pagos.',
                'Documentación administrativa necesaria para gestionar la relación comercial.',
            ]],
        ],
    ],
    [
        'title' => '4. Finalidades del tratamiento',
        'blocks' => [
            ['type' => 'p', 'text' => 'Los datos podrán utilizarse para:'],
            ['type' => 'ul', 'items' => [
                'Crear y administrar cuentas de usuario.',
                'Autenticar y autorizar accesos.',
                'Gestionar API keys y permisos.',
                'Registrar y controlar el consumo de servicios.',
                'Proporcionar soporte técnico.',
                'Administrar planes, suscripciones y contrataciones.',
                'Emitir y gestionar documentación comercial.',
                'Prevenir fraudes y accesos no autorizados.',
                'Detectar errores y mejorar el funcionamiento de la plataforma.',
                'Cumplir obligaciones legales y contractuales.',
            ]],
            ['type' => 'p', 'text' => 'Los datos no serán utilizados para finalidades incompatibles con aquellas para las que fueron recopilados, salvo que exista una base jurídica válida.'],
        ],
    ],
    [
        'title' => '5. Datos sensibles e información sanitaria',
        'blocks' => [
            ['type' => 'p', 'text' => 'Origen Salud proporciona recursos tecnológicos vinculados al sector sanitario, incluyendo catálogos, nomencladores, clasificaciones y terminologías clínicas.'],
            ['type' => 'p', 'text' => 'La utilización de estos recursos no implica necesariamente que la plataforma recopile historias clínicas o información identificable de pacientes.'],
            ['type' => 'rich', 'parts' => [
                ['text' => 'No se deberán transmitir datos personales identificables de pacientes ni información clínica sensible a través de las API o formularios generales de Origen Salud', 'strong' => true],
                ['text' => ', salvo que exista una funcionalidad expresamente habilitada, una finalidad legítima, una base jurídica adecuada y las medidas de seguridad y acuerdos correspondientes.'],
            ]],
            ['type' => 'p', 'text' => 'La información referente a la salud constituye una categoría de datos sensibles conforme a la Ley 25.326.'],
        ],
    ],
    [
        'title' => '6. Servicios de terceros e integraciones',
        'blocks' => [
            ['type' => 'p', 'text' => 'Para prestar determinados servicios, Origen Salud podrá utilizar proveedores tecnológicos externos.'],
            ['type' => 'p', 'text' => 'Entre ellos pueden encontrarse:'],
            ['type' => 'subheading', 'text' => 'Invoice Ninja'],
            ['type' => 'p', 'text' => 'Plataforma destinada a la gestión comercial, administrativa, de clientes, servicios, facturación y pagos.'],
            ['type' => 'subheading', 'text' => 'FreeScout'],
            ['type' => 'p', 'text' => 'Plataforma destinada a la gestión de solicitudes de soporte y comunicaciones con usuarios.'],
            ['type' => 'p', 'text' => 'También podrán utilizarse proveedores de infraestructura, alojamiento, correo electrónico, seguridad y servicios técnicos.'],
            ['type' => 'p', 'text' => 'Cada proveedor podrá tratar los datos estrictamente necesarios para prestar la función correspondiente, conforme a las condiciones contractuales y legales aplicables.'],
            ['type' => 'p', 'text' => 'Las integraciones mencionadas se aplicarán según su efectiva habilitación y utilización.'],
        ],
    ],
    [
        'title' => '7. Comunicación y transferencia de datos',
        'blocks' => [
            ['type' => 'p', 'text' => 'Los datos personales no serán vendidos ni comercializados como bases de datos.'],
            ['type' => 'p', 'text' => 'Podrán comunicarse a proveedores que intervengan en la prestación de los servicios, cuando resulte necesario y exista una base jurídica adecuada.'],
            ['type' => 'p', 'text' => 'También podrán comunicarse a autoridades públicas cuando exista una obligación legal o un requerimiento válido.'],
            ['type' => 'p', 'text' => 'Si se producen transferencias internacionales de datos, se deberán observar las condiciones y garantías exigidas por la legislación argentina.'],
        ],
    ],
    [
        'title' => '8. Conservación de la información',
        'blocks' => [
            ['type' => 'p', 'text' => 'Los datos serán conservados durante el tiempo necesario para cumplir las finalidades informadas.'],
            ['type' => 'p', 'text' => 'Podrán mantenerse determinados registros durante períodos adicionales cuando resulte necesario para:'],
            ['type' => 'ul', 'items' => [
                'Cumplir obligaciones legales.',
                'Gestionar relaciones contractuales.',
                'Resolver reclamos.',
                'Mantener registros de seguridad.',
                'Prevenir fraudes.',
                'Defender derechos ante eventuales controversias.',
            ]],
            ['type' => 'p', 'text' => 'Una vez cumplidas las finalidades y obligaciones aplicables, los datos serán eliminados, anonimizados o bloqueados según corresponda.'],
        ],
    ],
    [
        'title' => '9. Seguridad de la información',
        'blocks' => [
            ['type' => 'p', 'text' => 'Origen Salud implementa medidas técnicas y organizativas orientadas a proteger los datos personales frente a accesos no autorizados, pérdida, alteración o divulgación indebida.'],
            ['type' => 'p', 'text' => 'Entre las medidas que podrán utilizarse se encuentran:'],
            ['type' => 'ul', 'items' => [
                'Control de acceso y permisos.',
                'Autenticación de usuarios.',
                'Protección de credenciales.',
                'Cifrado de comunicaciones.',
                'Registros de actividad.',
                'Copias de seguridad.',
                'Actualizaciones y mantenimiento de infraestructura.',
                'Controles de seguridad de los servicios.',
            ]],
            ['type' => 'p', 'text' => 'Ningún sistema conectado a Internet puede garantizar seguridad absoluta. Por ello, se trabaja para reducir los riesgos y responder ante incidentes.'],
        ],
    ],
    [
        'title' => '10. Derechos de los titulares de datos',
        'blocks' => [
            ['type' => 'p', 'text' => 'Los titulares podrán ejercer los derechos reconocidos por la Ley 25.326, incluyendo:'],
            ['type' => 'ul', 'items' => [
                'Derecho de acceso.',
                'Derecho de rectificación.',
                'Derecho de actualización.',
                'Derecho de supresión cuando corresponda.',
                'Derecho a solicitar información sobre el tratamiento de sus datos.',
            ]],
            ['type' => 'p', 'text' => 'Las solicitudes deberán enviarse a:'],
            ['type' => 'email', 'email' => 'luis.uriarte@origen.ar'],
            ['type' => 'p', 'text' => 'Para proteger la información, podrá solicitarse acreditación razonable de identidad antes de responder.'],
            ['type' => 'p', 'text' => 'Los plazos legales aplicables serán respetados.'],
            ['type' => 'p', 'text' => 'La AAIP es el organismo de control de la Ley 25.326. El titular de los datos podrá acudir a dicho organismo ante eventuales incumplimientos.'],
        ],
    ],
    [
        'title' => '11. Cookies y tecnologías similares',
        'blocks' => [
            ['type' => 'p', 'text' => 'El sitio podrá utilizar cookies y tecnologías similares para:'],
            ['type' => 'ul', 'items' => [
                'Mantener sesiones de usuario.',
                'Recordar preferencias.',
                'Facilitar la navegación.',
                'Proteger los mecanismos de autenticación.',
                'Obtener estadísticas técnicas cuando corresponda.',
            ]],
            ['type' => 'p', 'text' => 'Las cookies estrictamente necesarias para el funcionamiento de los servicios podrán utilizarse sin perjuicio de las obligaciones de información aplicables.'],
            ['type' => 'p', 'text' => 'Cuando se incorporen tecnologías de análisis o seguimiento no esenciales, se informará sobre su finalidad y se implementarán los mecanismos de consentimiento que correspondan.'],
        ],
    ],
    [
        'title' => '12. Menores de edad',
        'blocks' => [
            ['type' => 'p', 'text' => 'Origen Salud no está dirigido específicamente a menores de edad.'],
            ['type' => 'p', 'text' => 'Cuando una funcionalidad requiera recopilar datos personales de menores, se deberán observar las disposiciones legales aplicables y las condiciones correspondientes para su tratamiento.'],
        ],
    ],
    [
        'title' => '13. Modificaciones de esta política',
        'blocks' => [
            ['type' => 'p', 'text' => 'Esta Política de Privacidad podrá actualizarse para reflejar cambios normativos, técnicos, operativos o en los servicios prestados.'],
            ['type' => 'p', 'text' => 'La versión vigente estará disponible en el sitio web de Origen Salud e indicará su fecha de actualización.'],
        ],
    ],
    [
        'title' => '14. Contacto y consultas',
        'blocks' => [
            ['type' => 'p', 'text' => 'Para consultas, solicitudes o reclamos relacionados con la privacidad y protección de datos personales:'],
            ['type' => 'dl', 'items' => [
                ['label' => 'Titular', 'value' => 'Luis Angel Uriarte'],
                ['label' => 'Rol', 'value' => 'Titular de Origen Salud.'],
                ['label' => 'Correo electrónico', 'value' => 'luis.uriarte@origen.ar', 'href' => 'mailto:luis.uriarte@origen.ar'],
                ['label' => 'Domicilio', 'value' => 'Gral. J. J. de Urquiza 4255, S3002EKO, Santa Fe, Santa Fe, Argentina.'],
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
                <li aria-current="page"><?= e($t('legal.privacy.title')) ?></li>
            </ol>
        </nav>

        <header class="mt-6">
            <span class="eyebrow"><?= e($t('footer.legal')) ?></span>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-ink sm:text-4xl"><?= e($t('legal.privacy.title')) ?></h1>
            <p class="lead mt-3"><?= e($t('legal.privacy.lead')) ?></p>
            <dl class="mt-5 flex flex-wrap gap-x-8 gap-y-2 text-sm text-muted">
                <div class="flex gap-2">
                    <dt class="font-semibold text-ink-soft"><?= e($t('legal.privacy.effective_label')) ?>:</dt>
                    <dd><?= e($t('legal.privacy.effective_date')) ?></dd>
                </div>
            </dl>
        </header>

        <?php if ($spanishNotice !== ''): ?>
            <div class="alert-box mt-6"><p><?= e($spanishNotice) ?></p></div>
        <?php endif; ?>

        <?php $legalSections = $privacySections; require __DIR__ . '/sections.php'; ?>

        <footer class="mt-10 rounded-2xl border border-line bg-paper p-5 text-sm leading-relaxed text-muted">
            <p>
                <?= e($t('legal.contact_label')) ?>:
                <a class="font-semibold text-teal-dark underline underline-offset-4"
                   href="mailto:<?= e($t('legal.privacy.contact_email')) ?>"><?= e($t('legal.privacy.contact_email')) ?></a>
            </p>
            <p class="mt-3">
                <a class="underline underline-offset-4" href="<?= e(I18n::localizedPath($locale, '/terminos')) ?>"><?= e($t('footer.legal_terms')) ?></a>
            </p>
            <p class="mt-3">© Origen Salud — Luis Angel Uriarte.</p>
        </footer>
    </div>
</section>

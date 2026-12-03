<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppIcon from '@/Components/AppIcon.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

defineProps({
    rutaRetorno: {
        type: String,
        default: '/login',
    },
    autenticado: {
        type: Boolean,
        default: false,
    },
});

const isDark = ref(false);

onMounted(() => {
    const saved = localStorage.getItem('theme');
    isDark.value =
        saved === 'dark' ||
        (saved === null && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', isDark.value);
});

const toggleTheme = () => {
    isDark.value = !isDark.value;
    document.documentElement.classList.toggle('dark', isDark.value);
    localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
};

const secciones = [
    {
        numero: '01',
        titulo: 'Identidad del responsable',
        parrafos: [
            'El Centro de Atención Múltiple #48 "Tonalpouhqui" (Educación Especial), a través de la Dirección Escolar, es responsable del tratamiento, resguardo y confidencialidad de los datos personales administrados dentro de la plataforma institucional FamilyLock.',
            'El acceso y uso del sistema están reservados exclusivamente al personal escolar autorizado conforme a sus funciones operativas y administrativas.',
        ],
    },
    {
        numero: '02',
        titulo: 'Datos personales y sensibles tratados',
        parrafos: [
            'Para el cumplimiento de las actividades escolares y de seguridad en puerta se recaban únicamente los datos estrictamente necesarios:',
        ],
        lista: [
            'Alumnado: matrícula escolar, nombre completo, nivel educativo, grado o taller, fotografía institucional, registro de asistencias y diagnóstico educativo especial (dato sensible tratado bajo reserva estricta).',
            'Madres, padres y tutores: nombre completo, parentesco, teléfono de contacto, correo electrónico opcional, vínculo con el alumnado y registro de participación en juntas o eventos escolares.',
            'Personal escolar: identificador institucional, nombre completo, puesto o área asignada, cuenta de acceso y bitácora de asistencias.',
            'Expedientes escolares privados: documentación administrativa o educativa resguardada de forma exclusiva por la Dirección.',
        ],
    },
    {
        numero: '03',
        titulo: 'Finalidades del tratamiento',
        parrafos: [
            'Los datos registrados en FamilyLock se utilizan exclusivamente para finalidades escolares y de protección de la comunidad educativa:',
        ],
        lista: [
            'Control de entradas y pase de lista diario mediante credenciales escolares con código QR.',
            'Verificación de identidad de tutores y personas autorizadas durante el acceso y entrega del alumnado.',
            'Organización del calendario escolar, convocatorias a juntas y confirmación de asistencia familiar.',
            'Generación de reportes estadísticos internos y seguimiento administrativo de la matrícula.',
            'Envío de avisos y comunicados escolares oficiales a través de los canales autorizados por la Dirección.',
        ],
    },
    {
        numero: '04',
        titulo: 'Medidas de seguridad técnicas y administrativas',
        parrafos: [
            'FamilyLock incorpora controles activos diseñados para proteger la integridad y confidencialidad de la información escolar:',
        ],
        lista: [
            'Control de acceso basado en perfiles institucionales (Director, Secretaria y Operador), limitando cada módulo a las atribuciones reales de cada puesto.',
            'Resguardo de expedientes y fotografías escolares en almacenamiento privado fuera de directorios públicos, servidos únicamente bajo sesión autorizada y sin almacenamiento en caché pública.',
            'Credenciales QR con firma digital verificable que omiten datos médicos, teléfonos y domicilios dentro del código escaneado.',
            'Registro de auditoría de inicios de sesión, generación de credenciales, altas, bajas y acciones administrativas.',
            'Modo kiosco bloqueable en puerta para impedir la consulta del padrón escolar desde la estación de escaneo.',
        ],
    },
    {
        numero: '05',
        titulo: 'Transferencias y confidencialidad',
        parrafos: [
            'Los datos personales y sensibles no se venden, ceden ni transfieren a terceros con fines comerciales o publicitarios.',
            'Únicamente podrán compartirse con autoridades educativas competentes o instancias legales cuando exista requerimiento fundado y motivado conforme a la normativa aplicable.',
        ],
    },
    {
        numero: '06',
        titulo: 'Derechos ARCO y actualización de datos',
        parrafos: [
            'Las madres, padres, tutores y el personal escolar pueden ejercer en cualquier momento sus derechos de Acceso, Rectificación, Cancelación y Oposición (ARCO), así como solicitar la actualización de contactos autorizados o la baja de registros no vigentes.',
            'Para ejercer estos derechos, la persona titular o tutor legal deberá acudir directamente a la Dirección del Centro de Atención Múltiple #48 "Tonalpouhqui" presentando identificación oficial vigente.',
        ],
    },
    {
        numero: '07',
        titulo: 'Conservación y cambios a esta política',
        parrafos: [
            'La información se conserva únicamente durante el tiempo necesario para el seguimiento académico, administrativo y de resguardo oficial del ciclo escolar correspondiente.',
            'Cualquier actualización a estas Políticas de Privacidad será publicada en esta misma sección dentro de FamilyLock.',
        ],
    },
];
</script>

<template>
    <div class="min-h-screen bg-[#FFF8F5] dark:bg-[#15100D] text-[#231A14] dark:text-[#F5EFE4] font-sans transition-colors duration-300">
        <Head title="Políticas de Privacidad" />

        <!-- Barra superior institucional -->
        <header class="bg-[#231A14] text-white border-b border-white/10 sticky top-0 z-30 no-print">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex items-center justify-between gap-4">
                <Link
                    :href="rutaRetorno"
                    class="inline-flex items-center gap-3 min-w-0 rounded-xl focus-visible:outline-2 focus-visible:outline-[#67B8B8]"
                >
                    <ApplicationLogo variant="horizontal" force-theme="dark" size="h-10 sm:h-11" alt="CAM #48 Tonalpouhqui" />
                </Link>

                <div class="flex items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        class="min-w-[44px] min-h-[44px] rounded-xl bg-white/10 hover:bg-white/15 border border-white/10 flex items-center justify-center text-[#F5EFE4] transition-colors cursor-pointer"
                        :title="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                        :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                        @click="toggleTheme"
                    >
                        <AppIcon v-if="!isDark" name="moon" size="w-4 h-4" />
                        <AppIcon v-else name="sun" size="w-4 h-4 text-[#DEA02B]" />
                    </button>

                    <Link
                        :href="rutaRetorno"
                        class="inline-flex items-center gap-2 min-h-[44px] px-4 rounded-xl bg-[#006A6A] hover:bg-[#004F50] text-xs font-bold text-white transition-colors"
                    >
                        <span>{{ autenticado ? 'Volver al panel' : 'Volver al inicio' }}</span>
                    </Link>
                </div>
            </div>
        </header>

        <main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
            <!-- Encabezado del documento -->
            <section class="premium-card-static p-6 sm:p-8 mb-6 border-t-4 border-t-[#962315] dark:border-t-[#D99B26]">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#962315] dark:text-[#FF8A77] mb-2">
                            Aviso Institucional de Protección de Datos
                        </p>
                        <h1 class="font-display font-black text-2xl sm:text-3xl text-[#231A14] dark:text-[#FFF8F5] tracking-tight">
                            Políticas de Privacidad
                        </h1>
                        <p class="mt-2 text-sm text-[#59413D] dark:text-[#D8C7BF] leading-relaxed max-w-2xl">
                            Centro de Atención Múltiple #48 "Tonalpouhqui" (Educación Especial). Lineamientos de
                            resguardo, confidencialidad y tratamiento de datos personales en FamilyLock.
                        </p>
                    </div>

                    <div class="shrink-0 inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-[#F5EFE4] dark:bg-[#2B211B] border border-[#E0BFB9] dark:border-white/10 text-xs font-semibold text-[#231A14] dark:text-[#F5EFE4] self-start">
                        <AppIcon name="shield" size="w-4 h-4 text-[#006A6A] dark:text-[#9FF1F0]" />
                        <span>Ciclo 2025-2026 · v1.4.9</span>
                    </div>
                </div>
            </section>

            <!-- Secciones normativas -->
            <div class="space-y-4">
                <article
                    v-for="seccion in secciones"
                    :key="seccion.numero"
                    class="premium-card-static p-6 sm:p-7"
                >
                    <div class="flex items-start gap-4">
                        <span class="w-9 h-9 rounded-xl bg-[#E6F8F7] dark:bg-[#006A6A]/25 border border-[#8CDDDD] dark:border-[#67B8B8]/35 text-[#006A6A] dark:text-[#9FF1F0] font-display font-black text-xs flex items-center justify-center shrink-0 tabular-nums">
                            {{ seccion.numero }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <h2 class="font-display font-bold text-lg text-[#231A14] dark:text-[#FFF8F5]">
                                {{ seccion.titulo }}
                            </h2>

                            <div class="mt-2.5 space-y-2.5 text-sm text-[#59413D] dark:text-[#D8C7BF] leading-relaxed">
                                <p v-for="(parrafo, idx) in seccion.parrafos" :key="idx">
                                    {{ parrafo }}
                                </p>
                            </div>

                            <ul
                                v-if="seccion.lista"
                                class="mt-3.5 space-y-2 text-sm text-[#231A14] dark:text-[#F5EFE4]"
                            >
                                <li
                                    v-for="(punto, idx) in seccion.lista"
                                    :key="idx"
                                    class="flex items-start gap-2.5 leading-relaxed"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full bg-[#006A6A] dark:bg-[#67B8B8] mt-2 shrink-0" aria-hidden="true"></span>
                                    <span>{{ punto }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </article>
            </div>

            <!-- Pie y retorno -->
            <footer class="mt-8 pt-6 border-t border-[#E0BFB9]/70 dark:border-white/10 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#745B56] dark:text-[#A7938A]">
                <p>
                    Centro de Atención Múltiple #48 "Tonalpouhqui" · Sistema Administrativo Escolar FamilyLock v1.4.9
                </p>
                <Link
                    :href="rutaRetorno"
                    class="no-print inline-flex items-center gap-1.5 min-h-[44px] font-semibold text-[#006A6A] dark:text-[#9FF1F0] hover:underline"
                >
                    <span>{{ autenticado ? 'Regresar al sistema' : 'Regresar a Iniciar Sesión' }}</span>
                </Link>
            </footer>
        </main>
    </div>
</template>

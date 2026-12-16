<?php

namespace Modules\Companies\UI;

use App\Http\PortalViewRenderer;
use Modules\Applications\Controllers\ApplicationsController;
use Modules\Applications\UI\ApplicationsUI;
use Modules\Chat\Controllers\ChatController;
use Modules\Chat\UI\ChatUI;
use Modules\Companies\Services\CompanyProfileService;
use Modules\Jobs\Controllers\JobsController;
use Modules\Jobs\UI\JobsUI;

final class CompaniesUI extends PortalViewRenderer
{
    /**
     * Estilos y animaciones propios del modulo (panel y perfil de empresa).
     */
    public static function styles(): string
    {
        return '
        /* Entrada del area de empresa */
        .company-page > * { animation: yeb-rise 0.3s cubic-bezier(0.22, 0.61, 0.36, 1) backwards; }
        .company-page > *:nth-child(2) { animation-delay: 0.04s; }
        .company-page > *:nth-child(3) { animation-delay: 0.08s; }
        .company-page > *:nth-child(4) { animation-delay: 0.12s; }
        .company-page > *:nth-child(n+5) { animation-delay: 0.16s; }

        /* Logo de la empresa: realce suave */
        .company-logo { transition: box-shadow 0.2s ease, transform 0.2s ease; }
        @media (hover: hover) {
            .company-logo:hover { transform: translateY(-1px); box-shadow: 0 14px 28px -18px rgba(15, 23, 42, 0.6); }
        }

        /* Tabla de empresas: filas alternas y aparicion escalonada */
        :where(#companyTable) tbody tr:nth-child(even) { background-color: #fbfcfe; }
        :where(#companyTable) tbody tr:nth-child(-n+10) { animation: yeb-row-in 0.24s ease-out backwards; }
        :where(#companyTable) tbody tr:nth-child(2) { animation-delay: 0.03s; }
        :where(#companyTable) tbody tr:nth-child(3) { animation-delay: 0.06s; }
        :where(#companyTable) tbody tr:nth-child(4) { animation-delay: 0.09s; }
        :where(#companyTable) tbody tr:nth-child(n+5) { animation-delay: 0.12s; }
        ';
    }

    public static function adminCompaniesView(array $companies): string
    {

        $rows = '';

        foreach ($companies as $c) {

            $dateFormatted = date('Y-m-d', strtotime($c['created_at']));



            $actionBtn = '

            <form method="post" action="?action=admin_delete_company" class="inline" onsubmit="return confirm(\'¿Estás seguro de eliminar la empresa \\\' ' . addslashes(self::e($c['name'])) . ' \\\'? Esta acción eliminará todas las vacantes asociadas publicadas por esta empresa.\')">

                <input type="hidden" name="csrf" value="' . self::e($_SESSION['csrf']) . '">

                <input type="hidden" name="company_id" value="' . $c['id'] . '">

                <button type="submit" class="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-100 hover:border-rose-300 transition shadow-sm">

                    ' . self::iconTrash('w-3.5 h-3.5') . ' Eliminar

                </button>

            </form>';



            $rows .= '

            <tr class="company-row border-t border-slate-100 hover:bg-slate-50/70 transition">

                <td class="px-4 py-3.5 text-xs text-slate-500 font-mono">#' . $c['id'] . '</td>

                <td class="px-4 py-3.5">

                    <div class="flex items-center gap-3">

                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#17457c] to-[#0f2d52] text-white font-extrabold text-xs">' . strtoupper(substr($c['name'], 0, 1)) . '</div>

                        <div>

                            <p class="font-bold text-sm text-slate-900">' . self::e($c['name']) . '</p>

                            <p class="text-xs text-slate-500 flex items-center gap-1">' . self::iconLocation('w-3 h-3 text-slate-400') . ' ' . self::e($c['city']) . '</p>

                        </div>

                    </div>

                </td>

                <td class="px-4 py-3.5 text-xs font-medium text-slate-700">' . self::e($c['industry'] ?: 'Reclutamiento') . '</td>

                <td class="px-4 py-3.5 text-xs text-slate-600">

                    <p>' . self::e($c['contact_email'] ?: 'Sin correo') . '</p>

                    <p class="text-xs text-slate-500">' . self::e($c['phone'] ?: '') . '</p>

                </td>

                <td class="px-4 py-3.5 text-xs">

                    <span class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700 border border-emerald-200">

                        ' . self::iconBriefcase('w-3.5 h-3.5') . ' ' . (int) ($c['jobs_count'] ?? 0) . '

                    </span>

                </td>

                <td class="px-4 py-3.5 text-xs">

                    <span class="inline-flex items-center gap-1 rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700 border border-blue-200">

                        ' . self::iconUser('w-3.5 h-3.5') . ' ' . (int) ($c['recruiters_count'] ?? 0) . '

                    </span>

                </td>

                <td class="px-4 py-3.5 text-xs text-slate-500 font-mono">' . $dateFormatted . '</td>

                <td class="px-4 py-3.5 text-right whitespace-nowrap">' . $actionBtn . '</td>

            </tr>';

        }



        if (!$rows) {

            $rows = '<tr><td colspan="8" class="p-12 text-center text-sm text-slate-400">No hay empresas registradas todavía.</td></tr>';

        }



        return '

        <div class="yeb-card min-w-0 bg-white p-4 sm:p-6">

            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-5">
                <div>
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 id="companyTableTitle" class="text-xl font-bold text-slate-900">Empresas</h2>
                        <span class="inline-flex rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">' . count($companies) . '</span>
                    </div>

                    <p class="text-sm text-slate-600 mt-1">Consulta los datos de contacto, las vacantes y los reclutadores de cada empresa.</p>

                </div>

                <div class="relative w-full lg:w-80 shrink-0">

                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 pointer-events-none">' . self::iconSearch('w-4 h-4') . '</span>

                    <input aria-label="Buscar en empresas" id="companySearchInput" onkeyup="filterCompanyTable()" type="text" placeholder="Buscar por nombre, sector o ciudad..." class="w-full rounded-xl border border-slate-200 pl-9 pr-3 py-2.5 text-sm text-slate-800 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-[#17457c]">
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200" role="region" aria-labelledby="companyTableTitle" tabindex="0">

                <table id="companyTable" class="w-full min-w-[900px] text-left text-sm">

                    <thead class="bg-slate-50 border-b border-slate-200">

                        <tr class="text-sm font-semibold leading-5 text-slate-600">

                            <th class="px-4 py-3 whitespace-nowrap">ID</th>

                            <th class="px-4 py-3 whitespace-nowrap">Empresa</th>

                            <th class="px-4 py-3 whitespace-nowrap">Sector</th>

                            <th class="px-4 py-3 whitespace-nowrap">Contacto</th>

                            <th class="px-4 py-3 whitespace-nowrap">Vacantes</th>

                            <th class="px-4 py-3 whitespace-nowrap">Reclutadores</th>

                            <th class="px-4 py-3 whitespace-nowrap">Fecha Alta</th>

                            <th class="px-4 py-3 text-right">Acción</th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100 bg-white">' . $rows . '</tbody>

                </table>

            </div>

        </div>

        <script>

        function filterCompanyTable() {

            var input = document.getElementById("companySearchInput");

            var filter = input.value.toLowerCase();

            var rows = document.querySelectorAll(".company-row");

            rows.forEach(function(row) {

                var text = row.textContent.toLowerCase();

                row.style.display = text.indexOf(filter) > -1 ? "" : "none";

            });

        }

        </script>';

    }


    public static function companyNav(string $active): string
    {

        $items = [

            'dashboard' => ['label' => 'Resumen', 'icon' => self::iconChart('w-4 h-4')],

            'company_jobs' => ['label' => 'Mis vacantes', 'icon' => self::iconBriefcase('w-4 h-4')],

            'company_applications' => ['label' => 'Candidatos', 'icon' => self::iconUser('w-4 h-4')],

            'company_messages' => ['label' => 'Mensajes', 'icon' => self::iconChat('w-4 h-4')],

            'company_profile' => ['label' => 'Perfil corporativo', 'icon' => self::iconBuilding('w-4 h-4')],

            'alerts' => ['label' => 'Mis alertas', 'icon' => self::iconBell('w-4 h-4')],

        ];

        $html = '<aside class="panel-rail"><nav class="profile-tabs company-tabs" aria-label="Área de empresa">';

        foreach ($items as $key => $item) {

            $isActive = ($key === $active);

            $class = $isActive ? 'active' : '';
            $html .= '<a class="' . $class . '"' . ($isActive ? ' aria-current="page"' : '') . ' href="?action=' . $key . '">' . $item['icon'] . '<span>' . $item['label'] . '</span></a>';

        }

        $html .= '</nav></aside>';

        return $html;

    }


    public static function companyArea(array $user, string $action, ?string $message, ?string $error, CompanyProfileService $companies, JobsController $jobsController, ApplicationsController $applicationsController, ?ChatController $chatController = null): string
    {

        $companyId = (int) ($user['company_id'] ?? 0);

        $company = $companyId > 0 ? $companies->find($companyId) : null;

        if (!$company) {

            return self::alerts($message, $companyId > 0

                ? 'No se encontró la empresa asociada a la cuenta.'

                : 'Tu cuenta no está asociada a ninguna empresa. Contacta al administrador para que te vinculen con una.');

        }

        $jobList = $jobsController->byCompany($companyId);

        $applicationList = $applicationsController->byCompany($companyId);

        $hasLogo = !empty($company['profile_photo_bytes']) || (!empty($company['profile_photo_path']) && !str_starts_with((string) $company['profile_photo_path'], 'db://') && is_file($company['profile_photo_path']));
        $profilePhoto = $hasLogo

            ? '<img src="?action=download_profile_photo&type=company&id=' . $companyId . '" alt="Logo" class="company-logo shrink-0 h-16 w-16 sm:h-20 sm:w-20 rounded-2xl object-cover border-2 border-slate-200 shadow-sm">'

            : '<div class="company-logo company-logo-empty shrink-0 h-16 w-16 sm:h-20 sm:w-20 rounded-2xl flex items-center justify-center bg-gradient-to-br from-[#17457c] to-[#0f2d52] text-white font-extrabold text-2xl shadow-sm border border-blue-900/20">' . strtoupper(substr($company['name'], 0, 1)) . '</div>';



        $headerBanner = '

        <div class="panel-intro company-intro">

            <div class="company-identity flex items-center gap-4 min-w-0 [overflow-wrap:anywhere]">

                ' . $profilePhoto . '

                <div>

                    <div class="flex flex-wrap items-center gap-2 mb-1.5">


                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-0.5 text-xs font-bold text-emerald-700 border border-emerald-200">

                            ' . self::iconCheck('w-3.5 h-3.5') . ' Empresa verificada

                        </span>

                    </div>

                    <h1 class="yeb-title [overflow-wrap:anywhere]">' . self::e($company['name']) . '</h1>

                    <p class="text-sm text-slate-500 mt-1 flex flex-wrap items-center gap-2">

                        <span class="font-medium text-slate-700">' . self::e($company['industry'] ?: 'Empresa Reclutadora') . '</span>

                        <span class="text-slate-300">·</span>

                        <span class="inline-flex items-center gap-1">' . self::iconLocation('w-3.5 h-3.5 text-slate-400') . ' ' . self::e($company['city']) . '</span>

                    </p>

                </div>

            </div>

            <img class="panel-art" src="' . self::assetUrl('empresa.svg') . '" alt="">
            <div class="company-action">
                <a href="?action=company_jobs#crear" class="inline-flex w-full md:w-auto justify-center whitespace-nowrap items-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-700">

                    ' . self::iconPlus('w-4 h-4') . ' Publicar vacante

                </a>

            </div>

        </div>';



        $content = self::alerts($message, $error) . '<section class="candidate-page company-page">' . self::companyNav($action) . $headerBanner;



        if ($action === 'company_profile') {

            $content .= self::companyProfileView($company, $user);

        } elseif ($action === 'company_jobs') {

            $content .= JobsUI::companyJobsView($jobList, $user);

        } elseif ($action === 'company_applications') {

            $content .= ApplicationsUI::companyApplicationsView($applicationList, $user);

        } elseif ($action === 'company_messages') {

            $conversations = $chatController ? $chatController->conversations($user) : [];

            $content .= ChatUI::companyMessagesView($conversations, $user);

        } else {

            $published = count(array_filter($jobList, fn(array $job): bool => $job['status'] === 'published'));

            $pending = count(array_filter($applicationList, fn(array $item): bool => in_array($item['status'], ['pending', 'review'], true)));



            $cards = '

            <div class="panel-metrics">

                <div class="yeb-card transition hover:shadow-md">
                    <span class="metric-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">' . self::iconBriefcase('w-5 h-5') . '</span>
                    <strong>' . $published . '</strong>
                    <span class="metric-label">Vacantes activas</span>
                </div>

                <div class="yeb-card transition hover:shadow-md">
                    <span class="metric-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">' . self::iconDocument('w-5 h-5') . '</span>
                    <strong>' . count($jobList) . '</strong>
                    <span class="metric-label">Total de vacantes</span>
                </div>

                <div class="yeb-card transition hover:shadow-md">
                    <span class="metric-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">' . self::iconClock('w-5 h-5') . '</span>
                    <strong>' . $pending . '</strong>
                    <span class="metric-label">Candidatos por evaluar</span>
                </div>

                <div class="yeb-card transition hover:shadow-md">
                    <span class="metric-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-purple-50 text-purple-600">' . self::iconUser('w-5 h-5') . '</span>
                    <strong>' . count($applicationList) . '</strong>
                    <span class="metric-label">Postulaciones</span>
                </div>

            </div>';



            $recent = '';

            foreach (array_slice($applicationList, 0, 5) as $item) {

                $statusConfig = match ($item['status']) {

                    'accepted' => ['label' => 'Aceptado', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],

                    'interview' => ['label' => 'Entrevista', 'class' => 'bg-blue-50 text-blue-700 border-blue-200'],

                    'review' => ['label' => 'En revisión', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],

                    'rejected' => ['label' => 'Rechazado', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],

                    default => ['label' => 'Pendiente', 'class' => 'bg-slate-50 text-slate-600 border-slate-200']

                };



                $recent .= '

                <a class="flex flex-wrap items-center justify-between gap-3 py-4 sm:px-3 [overflow-wrap:anywhere] hover:bg-slate-50/80 transition rounded-xl" href="?action=company_applications">

                    <div class="flex items-center gap-3">

                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-700 font-bold text-xs">' . strtoupper(substr($item['candidate_name'], 0, 1)) . '</div>

                        <div>

                            <h3 class="text-sm font-bold text-slate-900">' . self::e($item['candidate_name']) . '</h3>

                            <p class="text-xs text-slate-500 mt-0.5">' . self::e($item['title']) . '</p>

                        </div>

                    </div>

                    <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ' . $statusConfig['class'] . '">' . self::e($statusConfig['label']) . '</span>

                </a>';

            }



            $content .= $cards . '

            <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(17rem,34%)] gap-5">

                <article class="yeb-card min-w-0 bg-white p-4 sm:p-6">

                    <div class="flex flex-wrap gap-3 items-center justify-between pb-4 border-b border-slate-200 mb-2">

                        <div>

                            <h2 class="text-lg font-bold text-slate-900">' . self::iconUser('w-5 h-5 inline text-[#17457c]') . ' Postulaciones recientes</h2>



                        </div>

                        <a class="inline-flex items-center gap-1 text-xs font-bold text-[#17457c] hover:underline" href="?action=company_applications">

                            Ver candidatos ' . self::iconArrowRight('w-3.5 h-3.5') . '

                        </a>

                    </div>

                    <div class="divide-y divide-slate-100">' . ($recent ?: '<div class="panel-empty py-10 text-center text-sm text-slate-600">Aún no has recibido postulaciones. Publica una vacante para recibir perfiles.</div>') . '</div>

                </article>

                <div class="space-y-6">

                    <article class="rounded-2xl bg-gradient-to-br from-blue-50 to-white border border-blue-200 p-5 sm:p-6 text-slate-900 shadow-sm">

                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-100 mb-3">' . self::iconBriefcase('w-5 h-5 text-[#17457c]') . '</div>

                        <h2 class="text-xl font-bold">Amplía tu equipo</h2>

                        <p class="mt-2 text-sm text-slate-600 leading-relaxed">Describe el cargo, la modalidad y el salario para atraer a los candidatos adecuados.</p>

                        <a href="?action=company_jobs#crear" class="mt-5 inline-flex items-center gap-2 rounded-xl bg-amber-400 px-5 py-2.5 text-sm font-extrabold text-slate-950 transition hover:bg-amber-300 shadow-sm">

                            ' . self::iconPlus('w-4 h-4') . ' Crear vacante

                        </a>

                    </article>

                    <article class="yeb-card min-w-0 bg-white p-4 sm:p-6">

                        <h3 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">

                            ' . self::iconSpark('w-4 h-4 text-amber-500') . ' Buenas prácticas de contratación

                        </h3>

                        <ul class="space-y-2.5 text-xs text-slate-600">

                            <li class="flex items-start gap-2">' . self::iconCheck('w-4 h-4 text-emerald-600 flex-shrink-0 mt-0.5') . ' <span>Define claramente modalidad (remoto/híbrido) y rango salarial.</span></li>

                            <li class="flex items-start gap-2">' . self::iconCheck('w-4 h-4 text-emerald-600 flex-shrink-0 mt-0.5') . ' <span>Enfoca los requisitos en potencial y habilidades esenciales.</span></li>

                            <li class="flex items-start gap-2">' . self::iconCheck('w-4 h-4 text-emerald-600 flex-shrink-0 mt-0.5') . ' <span>Actualiza el estado de las postulaciones para dar certidumbre al postulante.</span></li>

                        </ul>

                    </article>

                </div>

            </div>';

        }



        return $content . '</section>';

    }


    public static function companyProfileView(array $company, array $user): string
    {

        return '

        <div class="max-w-4xl mx-auto">

            <article class="yeb-card min-w-0 bg-white p-4 sm:p-6">

                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200 mb-5 [overflow-wrap:anywhere]">

                    <div>

                        <h2 class="text-xl font-bold text-slate-900">Información corporativa</h2>

                        <p class="text-sm text-slate-500 mt-1">Estos datos se muestran a los candidatos que se postulen a tus vacantes.</p>

                    </div>


                </div>

                <form method="post" action="?action=save_profile" enctype="multipart/form-data" class="space-y-6">

                    <input type="hidden" name="csrf" value="' . self::e($_SESSION['csrf']) . '">

                    <div class="grid gap-5 md:grid-cols-2">

                        ' . self::fieldValue('name', 'Nombre de la empresa', $company['name']) . '

                        ' . self::fieldValue('city', 'Ciudad sede', $company['city']) . '

                        ' . self::fieldValue('industry', 'Sector o Industria', $company['industry']) . '

                        ' . self::fieldValue('size', 'Tamaño de la organización', $company['size']) . '

                        ' . self::fieldValue('website', 'Sitio web corporativo', $company['website'], 'url') . '

                        ' . self::fieldValue('phone', 'Teléfono de contacto', $company['phone']) . '

                        ' . self::fieldValue('contact_email', 'Correo de contacto corporativo', $company['contact_email'], 'email') . '

                        <div>

                            <label for="company-photo" class="block text-sm font-semibold text-slate-700 mb-1.5">Logo o imagen corporativa</label>

                            <input id="company-photo" type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" class="w-full min-w-0 text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-[#17457c] hover:file:bg-blue-100 border border-slate-200 rounded-xl p-1.5 bg-slate-50/50">

                        </div>

                    </div>

                    <div>

                        ' . self::fieldValue('description', 'Descripción y cultura de la empresa', $company['description'], 'textarea') . '

                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end">

                        <button class="inline-flex w-full sm:w-auto justify-center items-center gap-2 rounded-xl bg-[#17457c] px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-[#12365f]">

                            ' . self::iconCheck('w-4 h-4') . ' Guardar perfil corporativo

                        </button>

                    </div>

                </form>

            </article>



            <article class="yeb-card min-w-0 bg-white p-4 sm:p-6 mt-6">

                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200 mb-5 [overflow-wrap:anywhere]">

                    <div>

                        <h2 class="text-xl font-bold text-slate-900">Seguridad de la cuenta</h2>

                        <p class="text-sm text-slate-500 mt-1">Actualiza la contraseña con la que tu equipo de reclutamiento ingresa al portal.</p>

                    </div>

                    <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3.5 py-1 text-xs font-bold text-[#17457c] border border-blue-200">

                        ' . self::iconLock('w-3.5 h-3.5') . ' ' . self::e($user['email']) . '

                    </span>

                </div>

                ' . self::passwordChangeForm() . '

            </article>

        </div>' . self::passwordMatchScript();

    }


    /**

     * Perfil corporativo visto por un candidato que se postulo a sus vacantes.

     *

     * Nunca se muestra el numero de documento de la cuenta de la empresa.

     */

    public static function companyPublicProfile(array $company, ?array $user, ?string $message, ?string $error): string
    {

        $hasLogo = !empty($company['profile_photo_bytes']) || (!empty($company['profile_photo_path']) && !str_starts_with((string) $company['profile_photo_path'], 'db://') && is_file($company['profile_photo_path']));
        $logo = $hasLogo

            ? '<img src="?action=download_profile_photo&type=company&id=' . (int) $company['id'] . '" alt="Logo de la empresa" class="shrink-0 h-16 w-16 sm:h-20 sm:w-20 rounded-2xl object-cover border-2 border-slate-200 shadow-sm">'

            : '<div class="shrink-0 h-16 w-16 sm:h-20 sm:w-20 rounded-2xl flex items-center justify-center bg-gradient-to-br from-[#17457c] to-[#0f2d52] text-white font-extrabold text-2xl shadow-sm border border-blue-900/20">' . strtoupper(substr((string) $company['name'], 0, 1)) . '</div>';



        $facts = self::publicFact('Industria', $company['industry'] ?? null)

            . self::publicFact('Ciudad', $company['city'] ?? null)

            . self::publicFact('Tamaño del equipo', $company['size'] ?? null)

            . self::publicFact('Teléfono', $company['phone'] ?? null)

            . self::publicFact('Correo de contacto', $company['contact_email'] ?? null);



        $website = !empty($company['website'])

            ? '<a class="inline-flex items-center gap-1.5 text-xs font-bold text-[#17457c] hover:underline break-all" href="' . self::e($company['website']) . '" target="_blank" rel="noopener noreferrer">' . self::e($company['website']) . '</a>'

            : '';



        return self::alerts($message, $error) . '

        <div class="max-w-4xl mx-auto pb-10">

            <a href="?action=applications" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-[#17457c] mb-5 transition">' . self::iconArrowLeft('w-3.5 h-3.5') . ' Volver a mis aplicaciones</a>

            <article class="yeb-card min-w-0 bg-white p-4 sm:p-6">

                <div class="flex flex-col sm:flex-row sm:items-center gap-4 pb-5 border-b border-slate-200 [overflow-wrap:anywhere]">

                    ' . $logo . '

                    <div class="flex-1">

                        <div class="flex flex-wrap items-center gap-2 mb-1.5">

                            <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-0.5 text-xs font-bold text-[#17457c] border border-blue-200">' . self::iconBuilding('w-3.5 h-3.5') . ' Empresa</span>

                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-0.5 text-xs font-bold text-emerald-700 border border-emerald-200">' . self::iconCheck('w-3.5 h-3.5') . ' Verificada</span>

                        </div>

                        <h1 class="yeb-title [overflow-wrap:anywhere]">' . self::e($company['name']) . '</h1>

                        <p class="text-sm text-slate-500 mt-1">' . self::e($company['city']) . '</p>

                    </div>

                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 [overflow-wrap:anywhere]">' . $facts . '</div>

                ' . ($website ? '<div class="mt-5">' . $website . '</div>' : '') . '

            </article>

            ' . self::publicSection('Sobre la empresa', $company['description'] ?? null) . '

            <p class="mt-6 flex items-start gap-2 text-xs text-slate-500">' . self::iconShield('w-4 h-4') . ' Los datos de la cuenta de la empresa son privados y no se comparten con los candidatos.</p>

        </div>';

    }
}

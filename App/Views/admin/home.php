<?php
require __DIR__ . '../../../config/variables.php';

use App\Tools\SchoolDays;

$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };

$schoolTerm = isset($this->view->SchoolTermActive[0]->option_text) ? $this->view->SchoolTermActive[0]->option_text : null;
$unitNum = isset($this->view->unitControlCurrent[0]->option_value) ? $this->view->unitControlCurrent[0]->option_value : null;

$att = $this->view->todayAttendance;
$pendingExams = $this->view->pendingExams;
$attention = $this->view->attention;
$agenda = $this->view->agenda;
$days = $agenda['days'];
$today = $agenda['today'];

$monthNames = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$weekNames = ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'];
$firstDay = new \DateTimeImmutable($agenda['monthStart']);
$monthTitle = $monthNames[(int) $firstDay->format('n')] . ' ' . $firstDay->format('Y');
?>

<section id="home" class="m-home">

    <div class="row main-container">

        <div class="col-lg-11 mx-auto">

            <div class="m-page-head">
                <div>
                    <h5>Painel</h5>
                    <p><?= $schoolTerm ? 'Período letivo ' . $h($schoolTerm) . ($unitNum ? ' · ' . $h($unitNum) . 'º bimestre aberto' : '') : 'Nenhum período letivo ativo' ?></p>
                </div>
                <div class="m-actions">
                    <a href="/admin/pedagogico" class="btn btn-light"><i class="fas fa-inbox mr-2" aria-hidden="true"></i>Pendências</a>
                    <a href="/admin/observabilidade?aba=turmas" class="btn btn-primary"><i class="fas fa-users mr-2" aria-hidden="true"></i>Ver turmas</a>
                </div>
            </div>

            <!-- 1. Linha de indicadores (4 cards clicáveis) -->
            <div class="m-kpis m-home-kpis">

                <a class="card m-kpi m-kpi-link" href="/admin/aluno/lista">
                    <div class="m-kpi-icon"><i class="fas fa-user-graduate" aria-hidden="true"></i></div>
                    <div>
                        <div class="m-kpi-label">Alunos ativos</div>
                        <div class="m-kpi-value"><?= $h($this->view->studentTotal) ?></div>
                        <div class="m-kpi-sub">Ver lista de alunos</div>
                    </div>
                </a>

                <a class="card m-kpi m-kpi-link" href="/admin/observabilidade?aba=turmas">
                    <div class="m-kpi-icon"><i class="fas fa-clipboard-check" aria-hidden="true"></i></div>
                    <div>
                        <div class="m-kpi-label">Frequência de hoje</div>
                        <?php if (!$att['schoolDay'] || $att['expected'] === 0) { ?>
                            <div class="m-kpi-value m-kpi-value-sm">Sem aula hoje</div>
                            <div class="m-kpi-sub">Ver frequência das turmas</div>
                        <?php } else { ?>
                            <div class="m-kpi-value"><?= $h($att['pct']) ?>%</div>
                            <div class="m-kpi-sub"><?= $h($att['done']) ?> de <?= $h($att['expected']) ?> chamadas</div>
                        <?php } ?>
                    </div>
                </a>

                <a class="card m-kpi m-kpi-link" href="/admin/observabilidade?aba=professores" data-home-planning>
                    <div class="m-kpi-icon"><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i></div>
                    <div>
                        <div class="m-kpi-label">Planejamento em dia</div>
                        <div class="m-kpi-value" data-planning-value><span class="m-skeleton m-skeleton-val" aria-label="Carregando"></span></div>
                        <div class="m-kpi-sub" data-planning-sub><span class="m-skeleton m-skeleton-sub"></span></div>
                    </div>
                </a>

                <a class="card m-kpi m-kpi-link" href="/admin/avaliacoes?situacao=pendentes">
                    <div class="m-kpi-icon"><i class="fas fa-marker" aria-hidden="true"></i></div>
                    <div>
                        <div class="m-kpi-label">Notas pendentes</div>
                        <div class="m-kpi-value"><?= $h($pendingExams['count']) ?></div>
                        <div class="m-kpi-sub">
                            <?= $pendingExams['count'] > 0
                                ? $h($pendingExams['missingGrades']) . ($pendingExams['missingGrades'] === 1 ? ' nota em aberto' : ' notas em aberto')
                                : 'Tudo lançado' ?>
                        </div>
                    </div>
                </a>

            </div>

            <!-- 2. Precisa da sua atenção (2/3) + Agenda (1/3) -->
            <div class="m-home-main">

                <div class="card m-panel">
                    <div class="m-panel-head">
                        <h6>Precisa da sua atenção</h6>
                        <a href="/admin/pedagogico">Ver pendências</a>
                    </div>

                    <div data-home-attention>
                    <?php if ($attention) { ?>
                        <ul class="m-home-attention">
                            <?php foreach ($attention as $item) { ?>
                                <li>
                                    <a href="<?= $h($item['url']) ?>">
                                        <span class="m-home-att-main">
                                            <span class="m-pill m-pill-<?= $h($item['tone']) ?>"><?= $h($item['tag']) ?></span>
                                            <span class="m-home-att-text">
                                                <strong><?= $h($item['title']) ?></strong>
                                                <small><?= $h($item['meta']) ?></small>
                                            </span>
                                        </span>
                                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                    </a>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } else { ?>
                        <div class="m-empty">
                            <i class="fas fa-check-circle fa-2x mb-2 text-success" aria-hidden="true"></i>
                            <p>Nada pendente.</p>
                        </div>
                    <?php } ?>
                    </div>
                </div>

                <div class="card m-panel m-home-agenda">
                    <div class="m-panel-head">
                        <h6>Agenda · <?= $h($monthTitle) ?></h6>
                        <a href="/admin/cronograma">Ver cronograma</a>
                    </div>

                    <div class="m-home-mini-week" aria-hidden="true">
                        <?php foreach ($weekNames as $w) { ?><span><?= $h($w) ?></span><?php } ?>
                    </div>
                    <div class="m-cal-mini m-home-mini">
                        <?php
                        for ($i = 1; $i < (int) $firstDay->format('N'); $i++) {
                            echo '<span></span>';
                        }
                        for ($d = $firstDay; $d->format('Y-m') === $firstDay->format('Y-m'); $d = $d->modify('+1 day')) {
                            $ymd = $d->format('Y-m-d');
                            $kind = $days[$ymd]['kind'] ?? 'fora';
                            $label = SchoolDays::KINDS[$kind] ?? '';
                            $cls = 'is-day-' . $kind . ($ymd === $today ? ' is-today' : '');
                        ?>
                            <a class="<?= $h($cls) ?>" href="/admin/cronograma?visao=dia&amp;data=<?= $h($ymd) ?>" title="<?= $h($d->format('d/m') . ' · ' . $label) ?>"><?= $d->format('j') ?></a>
                        <?php } ?>
                    </div>

                    <h6 class="m-home-subhead">Próximos 14 dias</h6>
                    <?php if ($agenda['upcoming']) { ?>
                        <ul class="m-home-upcoming">
                            <?php foreach ($agenda['upcoming'] as $ev) { ?>
                                <li>
                                    <a href="<?= $h($ev['url']) ?>">
                                        <span class="m-home-up-date"><?= $h($ev['when']) ?></span>
                                        <span class="m-home-up-body">
                                            <strong><?= $h($ev['title']) ?></strong>
                                            <small><?= $h($ev['meta']) ?></small>
                                        </span>
                                    </a>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } else { ?>
                        <p class="m-cal-free mb-0">Sem eventos nem avaliações nos próximos 14 dias.</p>
                    <?php } ?>
                </div>

            </div>

            <!-- 3. Gráficos (Chart.js, dados de Observability::summarize) -->
            <div class="m-grid m-home-charts">

                <div class="card m-panel">
                    <div class="m-panel-head">
                        <h6>Frequência por segmento</h6>
                        <a href="/admin/observabilidade?aba=disciplinas">Observabilidade</a>
                    </div>
                    <div class="m-chart"><canvas id="homeChartStageAttendance"></canvas></div>
                </div>

                <div class="card m-panel">
                    <div class="m-panel-head">
                        <h6>Alunos em risco por turma</h6>
                        <a href="/admin/observabilidade?aba=turmas">Ver turmas</a>
                    </div>
                    <div class="m-chart"><canvas id="homeChartClassRisk"></canvas></div>
                </div>

            </div>

            <!-- 4. Atividades recentes (recolhido no celular) -->
            <div class="card m-panel admin-portal m-home-recent">
                <div class="m-panel-head">
                    <h6>Atividades recentes</h6>
                    <button type="button" class="btn btn-sm btn-light m-home-recent-toggle" data-home-recent-toggle aria-expanded="true" aria-controls="homeRecentBody">
                        <span data-label>Recolher</span> <i class="fas fa-chevron-down ml-1" aria-hidden="true"></i>
                    </button>
                </div>
                <div id="homeRecentBody" class="p-0 recent-activities">
                    <?php require '../App/Views/admin/management/components/recentActivities.php' ?>
                </div>
            </div>

        </div>

    </div>

</section>

<script>window.MATER_HOME = <?= json_encode($this->view->homeCharts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= asset('/assets/js/adminHome.js') ?>" defer></script>

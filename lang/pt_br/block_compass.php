<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Brazilian Portuguese strings for block_compass.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
$string['action_continue'] = 'Continuar';
$string['action_open'] = 'Acessar';
$string['action_review'] = 'Rever';
$string['action_start'] = 'Começar';
$string['addtofavourites'] = 'Adicionar aos favoritos';
$string['allcourses'] = 'Todos os cursos ({$a})';
$string['archive'] = 'Arquivar {$a}';
$string['archiveall'] = 'Arquivar todos';
$string['archiveallconfirm'] = 'Arquivar {$a} cursos dormentes? Eles saem da sua lista aqui e no bloco Visão geral dos cursos, e você pode trazer qualquer um de volta em Arquivados.';
$string['archiveallconfirm_one'] = 'Arquivar {$a} curso dormente? Ele sai da sua lista aqui e no bloco Visão geral dos cursos, e você pode trazê-lo de volta em Arquivados.';
$string['archived'] = 'Arquivados';
$string['archiveerror'] = 'Não foi possível arquivar o curso. Nada mais foi alterado.';
$string['archivenone'] = 'Não há nada para arquivar.';
$string['archiving'] = 'Arquivando…';
$string['attention_max'] = 'Cards por faixa';
$string['attention_max_desc'] = 'Quantos cursos cada faixa do primeiro andar mostra (Continuar, Novas inscrições, Favoritos). O restante é contado no card fantasma. Entre 1 e 12.';
$string['badge_new'] = 'Novo';
$string['cachedef_calendarstrip'] = 'A faixa de calendário, por usuário e por acesso';
$string['cachedef_categorymeta'] = 'Nomes, caminhos e contextos das categorias, compartilhados por todos os usuários';
$string['cachedef_coursefields'] = 'Valores dos campos personalizados de curso, compartilhados por todos os usuários';
$string['cachedef_coursemeta'] = 'Metadados de curso compartilhados por todos os usuários (nome, categoria, visibilidade, flag de conclusão, contexto)';
$string['cachedef_details'] = 'Progresso no curso, por usuário e curso';
$string['cachedef_filterfields'] = 'Os campos personalizados de curso que podem ser oferecidos como filtros';
$string['cachedef_inventory'] = 'Inventário de inscrições, por usuário';
$string['cachestores'] = 'Armazenamentos de cache';
$string['cachestores_desc'] = 'O Compass mantém sete caches de aplicação (coursemeta, categorymeta, coursefields, filterfields, inventory, details e calendarstrip) e foi projetado para sites muito grandes. Mapeie as sete definições para um armazenamento compartilhado em memória, de preferência Redis, em Administração do site > Plugins > Cache > Configuração. Sem um armazenamento compartilhado em memória o plugin continua funcionando, mas o desempenho pode ficar severamente degradado: cada visita ao Painel recorre ao armazenamento em arquivo de cada nó web.';
$string['calendar'] = 'Faixa de calendário';
$string['calendar_desc'] = 'Uma fileira de dias acima do primeiro nível, de alguns dias atrás até o fim do mês seguinte, com o peso do que cada dia reúne. Apontar um dia lista os seus itens com as ações que a Linha do tempo oferece.';
$string['calendar_enabled'] = 'Mostrar a faixa de calendário';
$string['calendar_enabled_desc'] = 'Desligada, a faixa não custa nada: nenhuma requisição, nenhuma consulta.';
$string['calendar_relevance'] = 'Pesar os dias por relevância';
$string['calendar_relevance_desc'] = 'O valor inicial da chave de cada usuário. Ligada, atividades avaliadas, cursos favoritos e entregas de hoje ou amanhã pesam mais; desligada, a cor de um dia segue apenas a quantidade de itens.';
$string['calendar_source_category'] = 'Eventos de categoria';
$string['calendar_source_course'] = 'Eventos de curso e das suas atividades';
$string['calendar_source_deadlines'] = 'Prazos e correções';
$string['calendar_source_group'] = 'Eventos de grupo';
$string['calendar_source_site'] = 'Eventos do site';
$string['calendar_source_user'] = 'Eventos pessoais';
$string['calendar_sources'] = 'Fontes do calendário';
$string['calendar_sources_desc'] = 'O que a faixa conta e um dia lista. Prazos são as atividades com algo a fazer e, para quem ensina, os envios aguardando correção.';
$string['calendar_style'] = 'Estilo da faixa';
$string['calendar_style_desc'] = 'Como cada dia é desenhado. O anel precisa de mais espaço por dia, por isso mostra menos dias de uma vez.';
$string['calendar_style_dots'] = 'Pontos';
$string['calendar_style_pulse'] = 'Barras de pulso';
$string['calendar_style_ring'] = 'Anel';
$string['calendar_where'] = 'Onde a faixa aparece';
$string['calendar_where_both'] = 'Painel e a página do Compass';
$string['calendar_where_dashboard'] = 'Somente no Painel';
$string['calendar_where_desc'] = 'As superfícies que mostram a faixa de calendário.';
$string['calendar_where_page'] = 'Somente na página do Compass';
$string['categoryindex'] = 'Categorias';
$string['chip_all'] = 'Todos';
$string['chip_favourites'] = 'Favoritos';
$string['chip_new'] = 'Novos';
$string['chip_pending'] = 'Aguardando aprovação';
$string['chip_scheduled'] = 'Agendado';
$string['clearfilters'] = 'Limpar filtros';
$string['compass:myaddinstance'] = 'Adicionar um novo bloco Compass ao Painel';
$string['completed'] = 'Concluído';
$string['connectionlost'] = 'Conexão perdida. Verifique sua internet e tente de novo.';
$string['coursearchived'] = '{$a} arquivado';
$string['coursesingroup'] = '{$a} cursos';
$string['coursesingroup_one'] = '{$a} curso';
$string['courseunarchived'] = '{$a} trazido de volta';
$string['crests'] = 'Instituições';
$string['deadline'] = 'Prazo de inscrição: {$a}';
$string['default_view'] = 'Visão padrão da lista completa de cursos';
$string['default_view_desc'] = 'Como a lista completa de cursos se abre para quem nunca escolheu: uma lista compacta ou cartões com a imagem do curso. A escolha de cada pessoa é lembrada e prevalece sobre esta.';
$string['dormant'] = 'Dormentes';
$string['dormant_months'] = 'Meses até um curso ficar dormente';
$string['dormant_months_desc'] = 'Um curso que você não abre há esse tanto de meses é recolhido num grupo Dormentes ao final da lista completa, em vez de engrossar a categoria dele. Um curso que você nunca abriu conta a partir da inscrição. Padrão 12.';
$string['emptyattention'] = 'Nada para mostrar aqui por enquanto.';
$string['enable_favourites'] = 'Mostrar favoritos';
$string['enable_favourites_desc'] = 'Mostra a faixa Favoritos e a estrela em cada card. A estrela é a mesma usada pelo bloco Visão geral dos cursos.';
$string['enable_page'] = 'Habilitar a página do Compass';
$string['enable_page_desc'] = 'Serve o conteúdo do bloco numa página própria, /blocks/compass/index.php, só com a barra de navegação e o rodapé do tema ao redor - sem regiões de blocos, sem outros blocos. Enquanto habilitada, "Compass" é oferecido como opção em "Página inicial para usuários" (Administração do site > Aparência > Navegação) e, quando essa configuração deixa a escolha ao usuário, nas preferências de cada um. Desabilitada, a página redireciona para o Painel.';
$string['enable_pending'] = 'Mostrar solicitações de inscrição aguardando aprovação';
$string['enable_pending_desc'] = 'Lista na lista completa de cursos as solicitações de inscrição que você enviou e que ainda aguardam decisão ou estão em lista de espera — uma linha na categoria dela com o selo "Inscrição em análise" ou "Em lista de espera", um chip "Aguardando aprovação" no painel de filtros e uma linha de aviso sob Novas inscrições. Requer o plugin Inscrição por solicitação (enrol_apply); sem ele esta configuração não faz nada.';
$string['enable_prewarm'] = 'Pré-aquecer usuários ativos';
$string['enable_prewarm_desc'] = 'Executa uma tarefa agendada noturna que aquece o inventário de cursos e as camadas compartilhadas de curso e categoria dos usuários ativos nos últimos "Pré-aquecer usuários ativos nos últimos" dias, para que a primeira visita ao Painel do dia leia o cache em vez de construí-lo. Desligado por padrão: sites com menos de algumas centenas de milhares de usuários não medirão a diferença. Sem um armazenamento compartilhado em memória como o Redis a tarefa aquece apenas o cache em arquivo do nó que executa o cron, que os nós web nunca leem.';
$string['enable_search'] = 'Mostrar a caixa de busca';
$string['enable_search_desc'] = 'Mostra a caixa de busca acima da lista completa de cursos. A busca filtra o que já está na página; nunca a recarrega.';
$string['enrolledago'] = 'Inscrito há {$a->when} · {$a->method}';
$string['enrolledagonomethod'] = 'Inscrito há {$a}';
$string['favouriteadded'] = '{$a} adicionado aos favoritos';
$string['favouriteerror'] = 'Não foi possível atualizar o favorito. Tente novamente.';
$string['favouriteremoved'] = '{$a} removido dos favoritos';
$string['filter'] = 'Filtrar';
$string['filter_fields'] = 'Campos personalizados de curso oferecidos como filtros';
$string['filter_fields_desc'] = 'Cada campo selecionado vira um grupo de chips no painel de filtros da lista completa de cursos. Só são oferecidos campos dos tipos Menu suspenso e Caixa de seleção visíveis a todos, e no máximo {$a} são usados, nesta ordem.';
$string['filter_fields_none'] = 'Ainda não há campo personalizado de curso do tipo Menu suspenso ou Caixa de seleção visível a todos. Crie um em Administração do site > Cursos > Campos personalizados de curso e ele passa a ser oferecido aqui.';
$string['filteractive'] = '{$a} filtros ativos';
$string['filteractive_one'] = '{$a} filtro ativo';
$string['filterby'] = 'Filtrar cursos';
$string['filterpanel'] = 'Filtros';
$string['filterupdated'] = 'Filtro atualizado. As contagens dos grupos seguem sendo os totais até o grupo ser aberto.';
$string['ghost_explore'] = 'Explorar todos';
$string['ghost_more'] = 'outros cursos';
$string['ghost_more_one'] = 'outro curso';
$string['group_depth'] = 'Profundidade de agrupamento';
$string['group_depth_desc'] = 'Profundidade de categoria, contada a partir do nível superior, que forma os grupos da lista completa de cursos. 1 agrupa por categoria de nível superior; 2 pelas subcategorias, e assim por diante. Cursos em categorias mais rasas agrupam na própria categoria.';
$string['hide_block_title'] = 'Ocultar o título do bloco';
$string['hide_block_title_desc'] = 'Exibe o bloco sem a barra de título; os títulos das faixas permanecem.';
$string['hide_page_title'] = 'Ocultar o título da página';
$string['hide_page_title_desc'] = 'Exibe a página do Compass sem o cabeçalho de página do tema, para o conteúdo começar mais perto da barra de navegação. O título permanece na página como um título de nível um visualmente oculto, para tecnologia assistiva. Só a página é afetada; o bloco no Painel segue "Ocultar o título do bloco".';
$string['inventory_max'] = 'Máximo de cursos listados por completo';
$string['inventory_max_desc'] = 'Acima desta quantidade de cursos a lista completa carrega primeiro os cabeçalhos dos grupos e as linhas de cada grupo conforme ele é aberto, com uma busca no servidor sobre todos os cursos. Até ela a lista inteira é enviada de uma vez e filtrada no navegador. Padrão 250.';
$string['javascriptrequired'] = 'É necessário JavaScript para exibir seus cursos.';
$string['lastaccessago'] = 'Último acesso há {$a}';
$string['lastaccessjustnow'] = 'Acessado agora mesmo';
$string['lastopened'] = 'Aberto {$a}';
$string['loaderror'] = 'Não foi possível carregar seus cursos.';
$string['loadingrows'] = 'Carregando…';
$string['neveropened'] = 'Nunca aberto';
$string['new_days'] = 'Dias em que uma inscrição é nova';
$string['new_days_desc'] = 'Um curso em que você foi inscrito há até este número de dias, e que nunca abriu, aparece em Novas inscrições.';
$string['nocompletion'] = 'Sem conclusão configurada';
$string['nocourses'] = 'Você ainda não está inscrito em nenhum curso.';
$string['noresults'] = 'Nenhum curso corresponde.';
$string['pagednote'] = 'Os grupos carregam ao serem abertos; a busca cobre todos os seus cursos.';
$string['pendingmeta'] = 'Acesso após a aprovação';
$string['pendingnotice'] = '{$a} solicitações de inscrição aguardando aprovação';
$string['pendingnotice_one'] = '{$a} solicitação de inscrição aguardando aprovação';
$string['pendingnoticelabel'] = 'Ver as solicitações de inscrição aguardando aprovação na lista completa de cursos';
$string['pendingnoticeview'] = 'ver';
$string['pluginname'] = 'Compass';
$string['prewarm'] = 'Pré-aquecimento';
$string['prewarm_budget_seconds'] = 'Orçamento de tempo do pré-aquecimento';
$string['prewarm_budget_seconds_desc'] = 'Por quanto tempo cada execução da tarefa de pré-aquecimento pode trabalhar. A tarefa para entre usuários quando o orçamento é atingido e retoma de onde parou na próxima execução. Mínimo de 60 segundos.';
$string['prewarm_days'] = 'Pré-aquecer usuários ativos nos últimos';
$string['prewarm_days_desc'] = 'Número de dias: apenas usuários que entraram dentro desta janela são pré-aquecidos. Padrão 7.';
$string['prewarm_desc'] = 'Opcionalmente preenche os caches dos usuários ativos recentemente fora do horário de pico, para que a primeira visita ao Painel do dia custe o mesmo que as seguintes.';
$string['privacy:metadata:preference:block_compass_calendar'] = 'A faixa de calendário como o usuário a deixou: a visão de estudo ou de ensino, quais itens mostra e se os dias são pesados por relevância.';
$string['privacy:metadata:preference:block_compass_explore'] = 'Como a lista completa de cursos foi deixada: a ordenação, o chip de situação, os chips de campo de curso e se o painel de filtros estava aberto.';
$string['privacy:metadata:preference:block_compass_view'] = 'A escolha de quem usa o bloco entre a visão em lista e a visão em cartões da lista completa de cursos.';
$string['progresserror'] = 'Não foi possível carregar parte do progresso.';
$string['progressloading'] = 'Carregando progresso';
$string['progresspercent'] = '{$a}% concluído';
$string['reconnecting'] = 'Reconectando… (tentativa {$a->attempt} de {$a->attempts})';
$string['reload'] = 'Recarregar cursos';
$string['reloading'] = 'Recarregando…';
$string['reloadpage'] = 'Recarregar página';
$string['removefromfavourites'] = 'Remover dos favoritos';
$string['resultsshown'] = '{$a} cursos exibidos';
$string['resultsshown_one'] = '{$a} curso exibido';
$string['retry'] = 'Tentar novamente';
$string['searchcourses'] = 'Buscar nos meus cursos';
$string['searchplaceholder'] = 'Filtrar por nome…';
$string['searchtooshort'] = 'Digite pelo menos {$a} caracteres';
$string['searchtruncated'] = 'Mostrando as primeiras {$a} correspondências';
$string['show_category'] = 'Mostrar a categoria nos cartões';
$string['show_category_desc'] = 'Imprime a categoria do curso nos cartões do primeiro andar e nos cartões da lista plana (A–Z, Recentes, busca). Um cartão dentro de um grupo de categoria nunca a imprime: o cabeçalho do grupo já a diz.';
$string['show_index'] = 'Mostrar o índice de categorias';
$string['show_index_desc'] = 'Mostra o índice lateral de categorias ao lado da lista completa de cursos em telas largas.';
$string['show_theme_badges'] = 'Mostrar os brasões institucionais do tema nos cartões';
$string['show_theme_badges_desc'] = 'Com o tema Boost Union institucional instalado, os cartões da primeira faixa e as linhas e cartões da lista completa de cursos mostram até três brasões institucionais do curso, os mesmos que o cartão de curso do próprio tema mostra. Ligado numa instalação nova; desligado num site atualizado de uma versão anterior do Compass.';
$string['showmore'] = 'Mostrar mais';
$string['sort_category'] = 'Por categoria';
$string['sort_name'] = 'A–Z';
$string['sort_recent'] = 'Recentes';
$string['sortby'] = 'Ordenar cursos';
$string['state_pending'] = 'Inscrição em análise';
$string['state_scheduled'] = 'Acesso a partir de {$a}';
$string['state_waitlisted'] = 'Em lista de espera';
$string['status'] = 'Situação';
$string['strip_continue'] = 'Continuar de onde parei';
$string['strip_favourites'] = 'Meus favoritos';
$string['strip_more_favourites'] = '+{$a} favoritos';
$string['strip_more_favourites_label'] = 'Ver os outros {$a} favoritos na lista completa de cursos';
$string['strip_more_favourites_label_one'] = 'Ver o outro {$a} favorito na lista completa de cursos';
$string['strip_more_favourites_one'] = '+{$a} favorito';
$string['strip_more_new'] = '+{$a} novos';
$string['strip_more_new_label'] = 'Ver as outras {$a} novas inscrições na lista completa de cursos';
$string['strip_more_new_label_one'] = 'Ver a outra {$a} nova inscrição na lista completa de cursos';
$string['strip_more_scheduled'] = '+{$a} mais';
$string['strip_more_scheduled_label'] = 'Ver as outras {$a} inscrições que começam mais tarde na lista completa de cursos';
$string['strip_more_scheduled_label_one'] = 'Ver a outra {$a} inscrição que começa mais tarde na lista completa de cursos';
$string['strip_new'] = 'Novas inscrições';
$string['strip_scheduled'] = 'Começam em breve';
$string['task_warm_active_users'] = 'Pré-aquecer o inventário de cursos dos usuários ativos recentemente';
$string['unarchive'] = 'Desarquivar {$a}';
$string['unarchiveerror'] = 'Não foi possível trazer o curso de volta. Nada mais foi alterado.';
$string['uncategorised'] = 'Sem categoria';
$string['view_cards'] = 'Cartões';
$string['view_list'] = 'Lista';
$string['viewas'] = 'Mostrar cursos como';
$string['viewerror'] = 'Não foi possível salvar a sua escolha de visão.';

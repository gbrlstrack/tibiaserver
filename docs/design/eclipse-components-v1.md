# Eclipse components v1

API inicial estável para migração. Importar `{% import 'eclipse/components/ui.html.twig' as ui %}`.

Macros: `ui.button({label,href?,type?,variant:'ruby'|'silver',name?,value?,disabled?,confirm?})`; `ui.field({id,name,label,type,value?,required?,maxlength?,autocomplete?,help?,error?,options?:[{value,label}]})`; `ui.alert(message,'info'|'error'|'success'|'warning')`; `ui.empty(title,text)`; `ui.stat(label,value)`; `ui.badge(label)`; `ui.avatar(src,name)`; `ui.pagination([{href,label,current}])`; `ui.icon(name,size?)`.

O campo nunca reexibe senha. Não usar Field quando a tela precisa de atributos JS/hook/validação que a API ainda não oferece: manter o input e aplicar `ec-field`, labels e componentes ao redor. Não perder IDs/hidden fields nem constraints para caber em macro.

Panel: `{% embed 'eclipse/components/panel.html.twig' with {heading:'...',heading_level:2} %}{% block body %}...{% endblock %}{% endembed %}`.
Table: `{% embed 'eclipse/components/table.html.twig' with {label:'...',caption:'...'} %}{% block head %}<thead>...</thead>{% endblock %}{% block rows %}<tr>...</tr>{% endblock %}{% endembed %}`.

No Twig vendorizado pelo MyAAC, importe o alias de macro dentro do bloco que o usa em um `embed`. Um alias importado apenas no template externo não renderiza chamadas no bloco interno. Confirme a presença dos campos e botões no HTML final.

Classes: ec-form, ec-field, ec-help, ec-field-error, ec-actions, ec-alert, ec-empty, ec-stats/ec-stat, ec-badge, ec-table-scroll/ec-table, ec-filters, ec-pagination, ec-avatar, ec-tabs, ec-stepper, ec-definitions, ec-article, ec-toolbar. Componentes são apresentação; autorização e URL segura permanecem responsabilidades do controller.

Todo override de tela deve preservar fallback: `{% if config('eclipse_enabled') %}...{% else %}{% include '@legacy/NOME.html.twig' %}{% endif %}`. Namespace legacy aponta para system/templates; overrides prévios do tema devem preservar sua implementação anterior em partial próprio quando necessário.

Cada frente edita exclusivamente domínio, CSS próprio e seus testes/docs. Arquivos de domínio CSS/JS são carregados pelo integrador apenas se existem. Regras globais e novos componentes precisam de solicitação ao integrador.

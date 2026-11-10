<?php
$twig=require __DIR__.'/../fixture/eclipse/bootstrap.php';
$source="{% import 'eclipse/components/ui.html.twig' as ui %}{{ ui.field({id:'password',name:'password_login',type:'password',label:'Senha',value:'SECRET',required:true}) }}{{ ui.field({id:'username',name:'account_login',label:'Conta',value:'<script>'}) }}{{ ui.button({label:'Entrar',type:'submit',name:'action',value:'login'}) }}{{ ui.alert('<erro>','error') }}{% embed 'eclipse/components/panel.html.twig' with {heading:'Conta',heading_level:2} %}{% block body %}{% embed 'eclipse/components/table.html.twig' %}{% block head %}<thead><tr><th>Nome</th></tr></thead>{% endblock %}{% block rows %}<tr><td>Teste</td></tr>{% endblock %}{% endembed %}{% endblock %}{% endembed %}";
$html=$twig->createTemplate($source)->render([]);
foreach(['name="password_login"','name="account_login"','type="submit"','&lt;script&gt;','&lt;erro&gt;','ec-table','eclipse-heading'] as $value){if(strpos($html,$value)===false)throw new RuntimeException('Missing component contract: '.$value);}
if(strpos($html,'SECRET')!==false)throw new RuntimeException('Password value leaked');
echo "PASS components: render, escaping, password protection, form contract, embedded panel/table\n";

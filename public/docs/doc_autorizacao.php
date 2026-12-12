<?php
require_once __DIR__ . '/doc_base.php';
registrarDocumentoNoHistorico('Termo de Autorização Gov.br', 'Autorização - ' . $assoc['nome'], 'autorizacao');
docHead('Termo de Autorização Gov.br – ' . $assoc['nome'], $autoprint);
?>
<div class="doc-wrapper">
<?php docToolbar($assoc['id'], 'autorizacao'); ?>
<div class="doc-page">

<h1 class="doc-h1"><?= htmlspecialchars(COL_NOME) ?></h1>
<p class="doc-subtitle">CNPJ <?= htmlspecialchars(COL_CNPJ) ?></p>
<hr class="doc-divider">
<h2 class="doc-h2" style="font-size:11pt">TERMO DE AUTORIZAÇÃO PARA ACESSO AO SISTEMA EMPREGA BRASIL
CARTEIRA DE TRABALHO DIGITAL, MEU INSS, E-SOCIAL, ECAC E PESQBRASIL,
MEDIANTE UTILIZAÇÃO DA CONTA GOV.BR.</h2>

<p class="doc-p indent">
    Eu, <strong><?= htmlspecialchars(strtoupper($assoc['nome'])) ?></strong>
    inscrito(a) no CPF: <strong><?= htmlspecialchars($assoc['cpf'] ?? '') ?></strong>,
    RG nº <strong><?= htmlspecialchars($assoc['rg'] ?? '') ?></strong>,
    residente e domiciliado(a) à <strong><?= htmlspecialchars(strtoupper(($assoc['endereco'] ?? '') . ' ' . ($assoc['numero'] ? 'Nº '.$assoc['numero'] : 'S/N'))) ?></strong>
    no Município de <?= htmlspecialchars($assoc['cidade'] ?? 'Bagre') ?>
    CEP: <strong><?= htmlspecialchars($assoc['cep'] ?? '') ?></strong>,
    <strong>AUTORIZO</strong>, por meio deste(a)
    <strong><?= htmlspecialchars(COL_NOME) ?></strong>,
    CNPJ: <strong><?= htmlspecialchars(COL_CNPJ) ?></strong>,
    a realizar, em meu nome, os seguintes atos:
</p>

<div style="margin:10pt 0 10pt 20pt;font-size:11pt;line-height:1.9">
    <p>1. Acesso ao sistema mediante utilização da minha conta Gov.br;</p>
    <p>2. Solicitar o benefício do seguro defeso do pescador artesanal ano 2025/2026,
    acompanhamento do requerimento e o cumprimento de eventuais exigências administrativas
    no processo, junto ao Ministério do Trabalho e Emprego (Emprega Brasil ou Carteira de
    Trabalho Digital);</p>
    <p>3. Acesso no MEU INSS, consulta e cumprimento de exigência seguro defeso 2024/2025;</p>
    <p>4. Acesso no E-social para emissão das guias do DAE;</p>
    <p>5. Acesso no ECAC, consulta e atualização dos dados inclusive endereço;</p>
    <p>6. Acesso no PesqBrasil, para solicitação de registro novo, cumprimento de exigência,
    manutenção do REAP anos 2021, 2022, 2023, 2024 e 2025.</p>
</div>

<p class="doc-p indent">
    Declaro, ainda, que esta autorização é concedida de forma livre, consciente e por prazo determinado
    até <strong>30/09/2026</strong>. Estou ciente de que a responsabilidade sobre a veracidade dos
    documentos e informações fornecidas é minha, e que esta autorização poderá ser revogada a qualquer
    tempo, mediante manifestação expressa por escrito.
</p>

<p style="text-align:right;font-size:11pt;margin-top:10pt">
    <?= htmlspecialchars(COL_CIDADE) ?>, <?= $data_ext ?>
</p>

<div class="sign-area" style="margin-top:16pt">
    <div style="font-size:10.5pt;line-height:2.4">
        <p>Assinatura do Pescador(a): ___________________________________________________</p>
        <p>Assinatura do Presidente da Entidade: ________________________________________</p>
        <p>Nome completo: <strong><?= htmlspecialchars(COL_PRESIDENTE) ?></strong></p>
        <p style="margin-top:10pt">TESTEMUNHA: ___________________________________________________</p>
        <p>CPF: ___________________________ &nbsp;&nbsp; RG: ___________________________</p>
    </div>
</div>

</div></div>
</body></html>

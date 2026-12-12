<?php
require_once __DIR__ . '/../../app/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}
$id = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
if (!$id) {
    header('Location: ../gerar_doc.php');
    exit;
}
$st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
$st->execute([$id]);
$assoc = $st->fetch();
if (!$assoc) {
    header('Location: ../gerar_doc.php');
    exit;
}

$autoprint = isset($_GET['print']) && $_GET['print'] === '1';

try {
    $pdo->prepare("INSERT INTO documentos (associado_id, tipo, titulo, conteudo) VALUES (?, ?, ?, ?)")
        ->execute([$id, 'Termo INSS Anexo VII', 'Termo INSS Anexo VII - ' . $assoc['nome'], 'termo_inss1|Gerado em: ' . date('Y-m-d H:i:s')]);
} catch (Exception $e) { /* ignora erro */
}

$meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$dia = intval(date('d'));
$mes = $meses[intval(date('m')) - 1];
$ano = date('Y');

$nome = strtoupper($assoc['nome']);
$cpf = $assoc['cpf'] ?? '';
$rg = $assoc['rg'] ?? '';
$endereco = strtoupper($assoc['endereco'] ?? '');
$numero = $assoc['numero'] ?: 'S/N';
$bairro = strtoupper($assoc['bairro'] ?? '');
$cidade = $assoc['cidade'] ?? 'Bagre';
$uf = $assoc['estado'] ?? 'PA';
$cep = $assoc['cep'] ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/svg+xml" href="/prog_colonia/favicon.svg">
    <link rel="icon" type="image/png" href="/prog_colonia/favicon-96x96.png" sizes="96x96">
    <link rel="shortcut icon" href="/prog_colonia/favicon.ico">
    <title>Termo INSS Anexo VII — <?= htmlspecialchars($nome) ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #e5e7eb;
            padding: 2px;
            font-family: 'Calibri', sans-serif;
        }

        .toolbar {
            max-width: 820px;
            margin: 0 auto 6px;
            display: flex;
            gap: 6px;
        }

        .btn-print {
            padding: 9px 20px;
            background: #1e3a5f;
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn-back {
            padding: 9px 20px;
            background: #fff;
            color: #374151;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .page {
            width: 210mm;
            height: 297mm;
            margin: 0 auto;
            background: #fff;
            padding: 1.0cm 1.5cm 2.5cm;
            /* topo reduzido; laterais e base mantidas */
            box-shadow: 0 2px 20px rgba(0, 0, 0, .15);
            position: relative;
            overflow: hidden;
        }

        .mte-header {
            display: flex;
            justify-content: center;
            margin-bottom: 4pt;
            margin-top: -10pt;
        }

        .mte-header img {
            width: 78px;
            height: 79px;
            object-fit: contain;
        }

        .section-title {
            text-align: center;
            margin-bottom: 2pt;
            font-size: 11.5pt;
            line-height: 1.05;
            font-weight: bold;
        }

        .section-sub {
            text-align: center;
            margin-bottom: 4pt;
            font-size: 11.5pt;
            font-weight: bold;
            line-height: 1.05;
        }

        .h1 {
            text-align: center;
            font-size: 12.2pt;
            margin-bottom: 7pt;
            font-weight: bold;
            line-height: 1.05;
        }

        .p {
            font-size: 12pt;
            line-height: 1.32;
            text-align: justify;
            margin-bottom: 5pt;
        }

        .list {
            border: 1px solid #000;
            padding: 7pt 9pt;
            margin: 3pt 0 6pt 0;
        }

        .list-row {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            padding: 3px 0;
        }

        .check {
            width: 18px;
            height: 18px;
            border: 1px solid #111;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 11pt;
            line-height: 1;
        }

        .check.on {
            background: #0f172a;
            color: #fff;
        }

        .list-text {
            font-size: 11pt;
            line-height: 1.4;
        }

        .date {
            margin-top: 1pt;
            font-size: 11pt;
            text-align: right;
        }

        .signatures {
            margin-top: 16pt;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 16pt;
        }

        .sign-line {
            border-top: 1px solid #000;
            margin-bottom: 4pt;
        }

        .sign-label {
            text-align: center;
            font-size: 10pt;
        }

        .signature-row {
            display: flex;
            gap: 18pt;
            align-items: flex-start;
            margin-top: 8pt;
        }

        .signature-row .sign-area {
            flex: 1;
            min-width: 240px;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            min-height: 95px;
        }

        .thumb-area {
            width: 90px;
            text-align: center;
        }

        .thumb-box {
            border: 1px solid #000;
            width: 90px;
            height: 90px;
            background: #f5f5f5;
            margin-top: 0pt;
        }

        .witness {
            margin-top: 10pt;
        }

        .witness-title {
            font-size: 10pt;
            margin-bottom: 4pt;
            font-weight: 600;
        }

        .witness-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 8pt;
        }

        .witness-block {
            border: 1px dashed #99999900;
            padding: 6pt 8pt;
            font-size: 10pt;
            line-height: 1.45;
        }

        .responsibility {
            margin-top: 10pt;
        }

        .box {
            border: 1px solid #00000000;
            padding: 8pt 10pt;
            font-size: 10.3pt;
            line-height: 1.32;
        }

        .box-title {
            text-align: center;
            font-weight: bold;
            margin-bottom: 3pt;
            font-size: 10.8pt;
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .toolbar {
                display: none !important;
            }

            .page {
                box-shadow: none;
                width: 210mm;
                height: 297mm;
                padding: 1.0cm 1.5cm 2.5cm;
                margin: 0;
                overflow: hidden;
            }

            .signatures {
                grid-template-columns: repeat(2, 1fr);
                gap: 16pt;
            }
        }
    </style>
</head>
<?php if ($autoprint): ?>
    <script>window.onload = function () { window.print(); };</script>
<?php endif; ?>

<body>
    <div class="toolbar">
        <button class="btn-print" onclick="window.print()">🖨️ Imprimir / Salvar PDF</button>
        <a class="btn-back" href="../gerar_doc.php?associado_id=<?= $assoc['id'] ?>">← Voltar</a>
    </div>

    <div class="page">
        <div class="mte-header">
            <img src="../css/brasao.png" alt="Brasão do MTE" width="78" height="79">
        </div>
        <div class="section-title">ANEXO VII</div>
        <div class="section-title">PORTARIA CONJUNTA Nº 1/DIRAT/DIRBEN/INSS, DE 12 DE MAIO DE 2017</div>
        <div class="section-sub">(Termo de Representação e Autorização de Acesso a Informações Previdenciárias)</div>
        <div class="h1">TERMO DE REPRESENTAÇÃO E AUTORIZAÇÃO DE ACESSO A</div>
        <div class="h1" style="margin-top:-6pt;">INFORMAÇÕES PREVIDENCIÁRIAS</div>

        <p class="p">Eu, <b><?= htmlspecialchars($nome) ?></b>, inscrito(a) no CPF nº
            <b><?= htmlspecialchars($cpf) ?></b>, RG nº <b><?= htmlspecialchars($rg) ?></b>, residente e domiciliado(a)
            em <b><?= htmlspecialchars($endereco) ?></b>, nº <b><?= htmlspecialchars($numero) ?></b>, Bairro
            <b><?= htmlspecialchars($bairro) ?></b>, Município de <b><?= htmlspecialchars($cidade) ?></b>, CEP
            <b><?= htmlspecialchars($cep) ?></b>, representado(a) pela <b>COLÔNIA DE PESCADORES Z-35 DE BAGRE</b>, CNPJ
            nº <b>02.992.490/0001-85</b>, AUTORIZO a referida Entidade, na pessoa de seus agentes autorizados, a ter
            acesso às informações previdenciárias necessárias e CONFIRO PODERES ESPECIAIS para me representar perante o
            INSS visando prestar informações, requerer serviços, acompanhar requerimentos, cumprir exigências, ter
            vistas e tomar ciência de decisões sobre processos de requerimento de benefícios operacionalizados pelo
            Instituto.
        </p>

        <div class="date"><?= htmlspecialchars($cidade) ?>, <?= $dia ?> de <?= $mes ?> de <?= $ano ?></div>

        <div class="signature-row">
            <div class="thumb-area">
                <div class="thumb-box"></div>
                <div class="sign-label" style="margin-top:6pt;">Polegar Direito</div>
            </div>
            <div class="sign-area">
                <div class="sign-line"></div>
                <div class="sign-label">Assinatura do(a) Representado(a)</div>
            </div>
        </div>

        <div class="witness">
            <div class="witness-title">Se o requerente for analfabeto, são obrigatórias duas testemunhas (anexar
                documento com foto e CPF):</div>
            <div class="witness-grid">
                <div class="witness-block">
                    <div>Nome: __________________________________</div>
                    <div>CPF: ___________________________________</div>
                    <div>Assinatura: _____________________________</div>
                </div>
                <div class="witness-block">
                    <div>Nome: __________________________________</div>
                    <div>CPF: ___________________________________</div>
                    <div>Assinatura: _____________________________</div>
                </div>
            </div>
        </div>

        <div class="responsibility">
            <div class="box-title">TERMO DE RESPONSABILIDADE</div>
            <div class="box">
                <p class="p" style="margin-bottom:8pt;">Por este Termo de Responsabilidade, comprometo-me a comunicar ao
                    INSS qualquer evento que possa anular esta Procuração, no prazo de trinta dias, a contar da data que
                    o mesmo ocorra, principalmente o óbito do segurado/pensionista, mediante apresentação da respectiva
                    certidão.</p>
                <p class="p" style="margin-bottom:4pt;">Estou ciente de que o descumprimento do compromisso ora
                    assumido, além de obrigar a devolução de importâncias recebidas indevidamente, quando for o caso,
                    sujeitar-me-á às penalidades previstas nos arts. 171 e 299, ambos do Código Penal.</p>
            </div>
            <div class="date" style="margin-top:0; text-align:right;"><?= htmlspecialchars($cidade) ?>, <?= $dia ?> de
                <?= $mes ?> de <?= $ano ?>
            </div>
            <div class="signatures" style="margin-top:20pt;">
                <div>
                    <div class="sign-line"></div>
                    <div class="sign-label">Assinatura do(a) Procurador(a)<br>ANTONIO EUCLIZANOR ALVES PANTOJA</div>
                </div>
            </div>
        </div>

        <div class="box" style="margin-top:22pt;">
            <strong>CÓDIGO PENAL</strong><br>
            <strong>Art. 171.</strong> Obter, para si ou para outrem, vantagem ilícita, em prejuízo alheio, induzindo ou
            mantendo alguém em erro, mediante artifício, ardil ou qualquer outro meio fraudulento.<br><br>
            <strong>Art. 299.</strong> Omitir, em documento público ou particular, declaração que devia constar, ou nele
            inserir ou fazer inserir declaração falsa ou diversa da que devia ser escrita, com o fim de prejudicar
            direito, criar obrigação ou alterar a verdade sobre fato juridicamente relevante.
        </div>
    </div>
</body>

</html>
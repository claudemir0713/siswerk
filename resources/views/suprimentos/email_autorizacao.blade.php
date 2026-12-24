@php
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');
    $qtd = count($notas);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light only">
<title>Autorização de pagamento pendente</title>
</head>
<body style="margin:0;padding:0;background:#eef2f7;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $qtd }} {{ $qtd === 1 ? 'nota aguarda' : 'notas aguardam' }} a sua autorização de pagamento · R$ {{ $m($total) }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef2f7;">
<tr><td align="center" style="padding:28px 12px;">
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#1e293b;">

        <tr><td style="background:#0f2a4a;background-image:linear-gradient(135deg,#0f2a4a 0%,#1b6b8a 100%);border-radius:18px 18px 0 0;padding:26px 32px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
                <td width="46" valign="middle"><div style="width:44px;height:44px;border-radius:12px;background:#ffffff;color:#0f2a4a;font-size:22px;font-weight:800;line-height:44px;text-align:center;">W</div></td>
                <td valign="middle" style="padding-left:12px;">
                    <div style="color:#ffffff;font-size:18px;font-weight:700;line-height:1.1;">Werk</div>
                    <div style="color:#a9c7dd;font-size:11px;letter-spacing:.12em;text-transform:uppercase;margin-top:3px;">Sistema de gestão{{ !empty($empresa) ? ' · ' . $empresa : '' }}</div>
                </td>
            </tr></table>
            <div style="color:#ffffff;font-size:26px;font-weight:800;line-height:1.2;margin-top:22px;">Autorização de pagamento</div>
            <div style="margin-top:10px;"><span style="display:inline-block;background:#fbbf24;color:#422006;font-size:12px;font-weight:700;border-radius:999px;padding:4px 12px;">Aguardando a sua decisão</span></div>
        </td></tr>

        <tr><td style="background:#ffffff;padding:30px 32px 8px 32px;">
            <p style="margin:0 0 14px 0;font-size:16px;line-height:1.5;">Olá, <b>{{ $nome }}</b>.</p>
            <p style="margin:0 0 22px 0;font-size:15px;line-height:1.6;color:#475569;">{{ $solicitante }} pediu a sua autorização para pagar {{ $qtd === 1 ? 'a nota de compra abaixo' : 'as ' . $qtd . ' notas de compra abaixo' }}. Você vê o DANFE, o pedido, o orçamento e a solicitação antes de decidir.</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f8fc;border:1px solid #dbe6f1;border-radius:14px;margin-bottom:22px;"><tr>
                <td style="padding:16px 20px;">
                    <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#64748b;font-weight:700;">Total a autorizar</div>
                    <div style="font-size:30px;font-weight:800;color:#0f2a4a;line-height:1.2;margin-top:2px;">R$ {{ $m($total) }}</div>
                </td>
                <td align="right" style="padding:16px 20px;">
                    <div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#64748b;font-weight:700;">{{ $qtd === 1 ? 'Nota' : 'Notas' }}</div>
                    <div style="font-size:30px;font-weight:800;color:#1b6b8a;line-height:1.2;margin-top:2px;">{{ $qtd }}</div>
                </td>
            </tr></table>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;font-size:14px;">
                <tr>
                    <td style="padding:0 0 8px 0;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#94a3b8;font-weight:700;border-bottom:2px solid #e2e8f0;">Nota e fornecedor</td>
                    <td align="right" style="padding:0 0 8px 0;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#94a3b8;font-weight:700;border-bottom:2px solid #e2e8f0;">Valor</td>
                </tr>
                @foreach ($notas as $n)
                <tr>
                    <td style="padding:11px 8px 11px 0;border-bottom:1px solid #eef2f7;"><div style="font-weight:700;color:#0f172a;">{{ $n['numero'] ?? $n['rotulo'] }}</div><div style="font-size:12.5px;color:#64748b;margin-top:1px;">{{ $n['fornecedor'] ?? '' }}</div></td>
                    <td align="right" valign="top" style="padding:11px 0;border-bottom:1px solid #eef2f7;font-weight:700;color:#0f172a;white-space:nowrap;">R$ {{ $m($n['total']) }}</td>
                </tr>
                @endforeach
            </table>
        </td></tr>

        <tr><td align="center" style="background:#ffffff;padding:26px 32px 10px 32px;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="#1d6fd8" style="border-radius:12px;background:#1d6fd8;">
                <a href="{{ $link }}" target="_blank" style="display:inline-block;padding:15px 38px;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:12px;font-family:'Segoe UI',Helvetica,Arial,sans-serif;">Ver detalhes e decidir &rarr;</a>
            </td></tr></table>
            <div style="font-size:13px;color:#64748b;margin-top:14px;line-height:1.5;">Link válido por <b>{{ $dias }} {{ $dias == 1 ? 'dia' : 'dias' }}</b> (até {{ $ate }}).</div>
        </td></tr>

        <tr><td style="background:#ffffff;padding:18px 32px 30px 32px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#fffbeb;border:1px solid #fde68a;border-radius:12px;"><tr><td style="padding:12px 16px;font-size:12.5px;line-height:1.5;color:#78350f;">
                <b>Segurança:</b> quem tem este link consegue aprovar ou recusar. Não o encaminhe. Se você não esperava este pedido, ignore este e-mail.
            </td></tr></table>
        </td></tr>

        <tr><td style="background:#f8fafc;border-top:1px solid #e2e8f0;border-radius:0 0 18px 18px;padding:18px 32px;">
            <div style="font-size:12px;color:#64748b;line-height:1.6;">O botão não abre? Copie e cole este endereço no navegador:<br><a href="{{ $link }}" style="color:#1d6fd8;word-break:break-all;">{{ $link }}</a></div>
            <div style="font-size:11.5px;color:#94a3b8;margin-top:10px;">Solicitado por {{ $solicitante }} · mensagem automática do Werk, não responda.</div>
        </td></tr>

    </table>
</td></tr>
</table>
</body>
</html>

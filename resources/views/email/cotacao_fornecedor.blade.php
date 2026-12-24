<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Solicitação de cotação</title>
</head>
<body style="margin:0;padding:0;background:#eef2f8;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#eef2f8;">{{ $empresa }} pede o seu preço de {{ $qtdItens }} {{ $qtdItens === 1 ? 'item' : 'itens' }}. Responda até {{ $validade }}.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f8;padding:28px 12px;">
<tr><td align="center">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 12px 32px rgba(15,40,80,.12);font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">

    {{-- topo com a logo --}}
    <tr><td style="background:#0f4c81;background-image:linear-gradient(120deg,#0b3a63 0%,#1769d8 100%);padding:30px 34px 26px;">
      <img src="{{ $logo }}" width="150" alt="Werk" style="display:block;border:0;height:auto;width:150px;max-width:150px;">
      <div style="margin-top:22px;font-size:12px;letter-spacing:1.4px;text-transform:uppercase;color:#bcd3f2;font-weight:600;">Solicitação de cotação de preços</div>
      <div style="margin-top:6px;font-size:23px;line-height:1.25;color:#ffffff;font-weight:700;">{{ $empresa }}</div>
    </td></tr>

    {{-- corpo --}}
    <tr><td style="padding:30px 34px 8px;">
      <p style="margin:0 0 12px;font-size:16px;line-height:1.55;">Olá, <b>{{ $fornecedor }}</b></p>
      <p style="margin:0;font-size:15px;line-height:1.6;color:#334155;">Precisamos do seu orçamento{!! $obra ? ' para a obra <b>' . e($obra) . '</b>' : '' !!}. Informe o <b>preço unitário</b> de cada item e envie — leva poucos minutos e não precisa de cadastro.</p>
    </td></tr>

    {{-- resumo --}}
    <tr><td style="padding:20px 34px 6px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f8fd;border:1px solid #e1eaf5;border-radius:14px;">
        <tr>
          <td width="50%" style="padding:14px 18px;border-right:1px solid #e1eaf5;">
            <div style="font-size:11px;letter-spacing:.8px;text-transform:uppercase;color:#64748b;font-weight:600;">Itens para cotar</div>
            <div style="margin-top:3px;font-size:20px;font-weight:700;color:#0f4c81;">{{ $qtdItens }}</div>
          </td>
          <td width="50%" style="padding:14px 18px;">
            <div style="font-size:11px;letter-spacing:.8px;text-transform:uppercase;color:#64748b;font-weight:600;">Responder até</div>
            <div style="margin-top:3px;font-size:20px;font-weight:700;color:#0f4c81;">{{ $validade }}</div>
          </td>
        </tr>
      </table>
    </td></tr>

    {{-- botão --}}
    <tr><td align="center" style="padding:26px 34px 8px;">
      <table role="presentation" cellpadding="0" cellspacing="0"><tr><td align="center" style="border-radius:12px;background:#1769d8;">
        <a href="{{ $url }}" target="_blank" style="display:inline-block;padding:15px 38px;font-size:16px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:12px;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">Responder cotação &nbsp;&rarr;</a>
      </td></tr></table>
    </td></tr>

    {{-- avisos --}}
    <tr><td style="padding:22px 34px 4px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fffbeb;border:1px solid #f3dfa2;border-radius:12px;">
        <tr><td style="padding:14px 18px;font-size:13.5px;line-height:1.6;color:#7a4a05;">
          <b>Antes de enviar, informe:</b><br>
          &bull; se os preços são <b>com ou sem CBS/IPI</b>;<br>
          &bull; se há <b>frete</b> (e o valor). Ele será rateado entre os itens e entra no custo de cada produto.<br>
          Se não informar CBS/IPI nem frete, o preço digitado será considerado o <b>valor final</b> que a {{ $empresa }} vai pagar.
        </td></tr>
      </table>
    </td></tr>

    {{-- link de reserva --}}
    <tr><td style="padding:20px 34px 28px;">
      <p style="margin:0 0 4px;font-size:12.5px;color:#64748b;">Se o botão não funcionar, copie e cole este endereço no navegador:</p>
      <p style="margin:0;font-size:12.5px;line-height:1.5;word-break:break-all;"><a href="{{ $url }}" target="_blank" style="color:#1769d8;text-decoration:underline;">{{ $url }}</a></p>
    </td></tr>

    {{-- rodapé --}}
    <tr><td style="background:#f8fafc;border-top:1px solid #e8eef6;padding:18px 34px;font-size:12px;line-height:1.55;color:#94a3b8;">
      Este link é pessoal e vale até <b>{{ $validade }}</b>. Você recebeu esta mensagem porque {{ $empresa }} solicitou a sua cotação. Em caso de dúvida, responda este e-mail.
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>

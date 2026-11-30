<?php
declare(strict_types=1);

function cps_imei_ticket(int $id): array {
    $fields = ['ticket_ref','stage_id','sale_order_id','x_studio_so_imei_serial',
        'x_studio_san_pham_danh_muc','x_studio_cua_hang_tiep_nhan'];
    $rows = cps_imei_read('helpdesk.ticket',[['id','=',$id]],$fields,1);
    if (!$rows) {
        throw new DomainException('Không tìm thấy Ticket trong phạm vi được phép đọc.');
    }
    return $rows[0];
}

function cps_imei_latest_note(int $id): array {
    $notes = cps_imei_read('mail.message', [
        ['model','=','helpdesk.ticket'], ['res_id','=',$id], ['subject','=','CellphoneS: xác minh IMEI'],
        ['subtype_id.internal','=',true],
    ], ['body','date'], 1, 'id desc');
    return $notes[0] ?? [];
}

function cps_imei_verify_ticket(int $id): array {
    $ticket = cps_imei_ticket($id);
    $imei = trim((string)$ticket['x_studio_so_imei_serial']);
    $product = (int)($ticket['x_studio_san_pham_danh_muc'][0] ?? 0);
    $order = (int)($ticket['sale_order_id'][0] ?? 0);
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh'));
    $result = ['Ticket'=>$ticket['ticket_ref'] ?: $id, 'IMEI'=>$imei ?: 'Chưa có',
        'Đối chiếu'=>'Chưa đủ dữ liệu','Thời hạn'=>'Chưa xác định','Hết hạn'=>'Chưa xác định',
        'Căn cứ'=>'Thiếu đơn, biến thể, nơi tiếp nhận hoặc IMEI.',
        'Kiểm tra lúc'=>$now->format('Y-m-d H:i:s P').' (dùng ngày xác minh)'];
    if ($imei !== '' && $product && $order && $ticket['x_studio_cua_hang_tiep_nhan']) {
        $domain = cps_imei_delivery_domain();
        $domain[] = ['lot_id.name','=',$imei];
        $lines = cps_imei_read('stock.move.line',$domain,['picking_id','product_id','lot_id']);
        $result['Căn cứ'] = 'Chưa tìm thấy phiếu thực giao cho serial.';
        $picks = $lines ? cps_imei_read('stock.picking', [
            ['id','in',array_values(array_unique(array_column(array_column($lines,'picking_id'),0)))]
        ], ['name','sale_id']) : [];
        $picks = array_column($picks,null,'id');
        $evidence = [];
        $matched = [];
        foreach ($lines as $line) {
            $p = $picks[$line['picking_id'][0]] ?? null;
            if (!$p || !$p['sale_id']) {
                continue;
            }
            $evidence[] = $p['name'].' / '.$p['sale_id'][1];
            if ($p['sale_id'][0] === $order && $line['product_id'][0] === $product) {
                $matched[] = $line;
            }
        }
        if ($evidence) {
            $result['Căn cứ'] = implode(', ',array_unique($evidence));
            $result['Đối chiếu'] = $matched ? 'Khớp' : (count($evidence) === count($lines) ? 'Không khớp' : 'Chưa đủ dữ liệu');
        }
        if ($matched) {
            $lookup = cps_imei_lookup($imei,$now->format('Y-m-d'));
            if (isset($lookup['Cảnh báo'])) {
                throw new RuntimeException('Đọc chứng từ chưa hoàn tất.');
            }
            $records = $lookup['Hồ sơ'];
            if (count($lines) > 1 || $lookup['Thời hạn'] === 'Cần kiểm tra lại') {
                $result['Thời hạn'] = 'Cần kiểm tra lại';
            } elseif ($records && (int)$records[0]['odoo_picking_id'] === $matched[0]['picking_id'][0]
                && (int)$records[0]['odoo_lot_id'] === $matched[0]['lot_id'][0]
                && (int)$records[0]['odoo_order_id'] === $order && (int)$records[0]['odoo_product_id'] === $product) {
                $result['Thời hạn'] = $lookup['Thời hạn'];
                $result['Hết hạn'] = $records[0]['warranty_end'] ?: 'Chưa xác định';
            } else {
                $result['Căn cứ'] .= ' — chưa có hồ sơ tương ứng với lần giao này.';
            }
        }
    }
    // Only add an internal note. Preserve the employee's technical conclusion.
    $signature = substr(hash('sha256',serialize([$ticket, array_slice($result,0,-1),$now->format('Y-m-d')])),0,24);
    $marker = '[IMEI:'.$signature.']';
    $previous = cps_imei_latest_note($id);
    if (cps_imei_ticket($id) !== $ticket) {
        throw new DomainException('Ticket vừa thay đổi. Hãy xác minh lại.');
    }
    if (str_contains((string)($previous['body'] ?? ''),$marker)) {
        $result['Ghi chú'] = 'Kết quả hiện hành đã được ghi trên Ticket.';
        return $result;
    }
    $note = "Xác minh IMEI hiện hành (thay thế kết quả xác minh trước).\n";
    foreach ($result as $label=>$value) {
        $note .= "$label: $value\n";
    }
    $posted = odoo_call('helpdesk.ticket','message_post',['ids'=>[$id],'subject'=>'CellphoneS: xác minh IMEI',
        'body'=>$note.$marker,'subtype_xmlid'=>'mail.mt_note']);
    if (!($posted['result'] ?? $posted)) {
        throw new RuntimeException('Odoo chưa xác nhận ghi chú.');
    }
    return $result;
}

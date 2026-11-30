<?php
declare(strict_types=1);

const CPS_IMEI_LOCATIONS = ['CH01' => 13, 'CH02' => 14];

function cps_imei_delivery_domain(): array {
    return [['state','=','done'], ['picking_id.state','=','done'],
        ['picking_id.picking_type_id.code','=','outgoing'], ['location_dest_id.usage','=','customer'],
        ['picking_id.return_id','=',false], ['picking_id.sale_id','!=',false],
        ['product_id.tracking','=','serial'], ['quantity','>',0]];
}

function cps_imei_sync_delivery(int $id): array {
    $pick = cps_imei_read('stock.picking', [['id','=',$id], ['state','=','done'],
        ['picking_type_id.code','=','outgoing'], ['location_dest_id.usage','=','customer'],
        ['return_id','=',false], ['sale_id','!=',false]], ['sale_id','partner_id','date_done'], 1);
    if (!$pick) {
        throw new DomainException('Không tìm thấy phiếu giao bán đã hoàn tất và đủ điều kiện.');
    }
    $pick = $pick[0];
    $domain = cps_imei_delivery_domain();
    $domain[] = ['picking_id','=',$id];
    $lines = cps_imei_read('stock.move.line', $domain, ['lot_id','product_id','location_id','quantity']);
    if (!$lines) {
        throw new DomainException('Chưa có máy quản lý theo serial thực giao.');
    }
    $ids = [];
    foreach ($lines as $line) {
        $lot = (int)($line['lot_id'][0] ?? 0);
        if (!$lot || isset($ids[$lot]) || (float)$line['quantity'] !== 1.0) {
            throw new DomainException('Dòng giao thiếu serial, lặp serial hoặc số lượng khác 1.');
        }
        $ids[$lot] = $lot;
    }
    $lots = array_column(cps_imei_read('stock.lot', [['id','in',array_values($ids)]], ['name','product_id']), null, 'id');
    $dates = ['start'=>null,'end'=>null];
    if (!empty($pick['date_done'])) {
        try {
            $dates = array_map(static fn($date) => str_replace('/', '-', $date), cellphone_warrantly_dates($pick['date_done']));
        } catch (InvalidArgumentException $e) { /* Ngày Odoo không hợp lệ: lưu NULL. */ }
    }
    cps_imei_schema();
    foreach ($lines as $line) {
        $lotId = $line['lot_id'][0];
        $lot = $lots[$lotId] ?? [];
        $imei = trim((string)($lot['name'] ?? ''));
        if ($imei === '' || strlen($imei) > 64 || ($lot['product_id'][0] ?? null) !== $line['product_id'][0]) {
            throw new DomainException('Serial hoặc biến thể trên dòng thực giao cần kiểm tra lại.');
        }
        cellphones_save_warranty_record([
            'imei'=>$imei, 'odoo_picking_id'=>$id, 'odoo_lot_id'=>$lotId, 'odoo_product_id'=>$line['product_id'][0],
            'odoo_order_id'=>$pick['sale_id'][0], 'odoo_customer_id'=>$pick['partner_id'][0] ?? 0,
            'branch_code'=>array_search($line['location_id'][0], CPS_IMEI_LOCATIONS, true) ?: null,
            'purchase_date'=>$dates['start'], 'warranty_start'=>$dates['start'], 'warranty_end'=>$dates['end'],
        ]);
    }
    return ['Phiếu giao'=>$id, 'Số máy đã đồng bộ'=>count($lines)];
}

function cps_imei_status(array $rows, string $date): string {
    if (!$rows) {
        return 'Chưa có hồ sơ bảo hành';
    }
    if (count($rows) > 1) {
        return 'Cần kiểm tra lại';
    }
    $r = $rows[0];
    if (!$r['warranty_start'] || !$r['warranty_end'] || $date < $r['warranty_start']) {
        return 'Chưa xác định';
    }
    return $date <= $r['warranty_end'] ? 'Còn hạn' : 'Hết hạn';
}

function cps_imei_lookup(string $imei, ?string $date = null): array {
    $date ??= (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    $rows = cps_imei_records($imei);
    $data = ['IMEI'=>$imei,'Ngày đối chiếu'=>$date,'Thời hạn'=>cps_imei_status($rows,$date),'Hồ sơ'=>$rows];
    if (!$rows) {
        return $data;
    }
    $lots = array_map('intval',array_column($rows,'odoo_lot_id'));
    try {
        $domain = cps_imei_delivery_domain();
        $domain[] = ['lot_id','in',$lots];
        $deliveries = cps_imei_read('stock.move.line',$domain,['picking_id','lot_id','product_id','date','location_id']);
        $returns = cps_imei_read('stock.move.line',[['lot_id','in',$lots],['state','=','done'],
            ['move_id.origin_returned_move_id','!=',false]], ['picking_id','date','location_id']);
        if ($returns || count($deliveries) > 1) {
            $data['Thời hạn'] = 'Cần kiểm tra lại';
        }
        $data['Giao máy'] = $deliveries;
        $data['Trả hàng'] = $returns;
        $data['Tiếp nhận'] = cps_imei_read('helpdesk.ticket',[['x_studio_so_imei_serial','=',$imei]],
            ['ticket_ref','create_date','stage_id','x_studio_cua_hang_tiep_nhan']);
        $data['Sửa chữa'] = cps_imei_read('repair.order',[['lot_id','in',$lots]],['name','state','create_date','location_id']);
        $links = [];
        foreach ($rows as $row) {
            foreach (['odoo_picking_id'=>'stock.picking','odoo_order_id'=>'sale.order'] as $field=>$model) {
                $id = (int)$row[$field];
                $url = rtrim(ODOO_BASE_URL,'/').'/web#model='.$model.'&id='.$id.'&view_type=form';
                $links[$model.' #'.$id] = $url;
            }
        }
        $data['Chứng từ Odoo'] = $links;
    } catch (Throwable $e) {
        $data['Cảnh báo'] = 'Chưa xác minh đầy đủ lịch sử mới từ Odoo.';
    }
    return $data;
}

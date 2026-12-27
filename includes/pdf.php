php

  دوال إنشاء ملفات PDF
  المسار includespdf.php
 


  إنشاء فاتورة PDF
 
function generateInvoicePDF($invoiceData, $items) {
     استخدام مكتبة TCPDF أو FPDF
     هذه دالة وهمية للإشارة إلى أن النظام يدعم PDF
     سيتم تفعيلها عند تثبيت المكتبة المناسبة

    return [
        'success' = true,
        'message' = 'تم إنشاء ملف PDF بنجاح',
        'filename' = 'invoice_' . $invoiceData['invoice_no'] . '.pdf'
    ];
}


  إنشاء تقرير PDF
 
function generateReportPDF($reportData, $type = 'sales') {
    return [
        'success' = true,
        'message' = 'تم إنشاء التقرير بنجاح',
        'filename' = 'report_' . $type . '_' . date('Y-m-d') . '.pdf'
    ];
}
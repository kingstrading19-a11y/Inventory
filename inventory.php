<?php
require_once 'config/config.php';
require_once 'config/db.php';
require_once 'includes/functions.php';

require_login();

$page_title = 'Inventory';
include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>Inventory Management</h2>
    <div>
        <?php if (is_admin()): ?>
            <a href="add_item.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add Item</a>
        <?php endif; ?>
        <a href="import_export.php" class="btn btn-success"><i class="fas fa-file-csv"></i> Import/Export</a>
        <select id="printRotationSelect" class="form-select d-inline-block" style="width:auto;">
            <option value="0">Print: 0°</option>
            <option value="90">Print: 90°</option>
            <option value="270">Print: 270°</option>
        </select>
        <button type="button" class="btn btn-outline-secondary" id="printBarcodesBtn"><i class="fas fa-print"></i> Print Barcodes</button>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped datatable" width="100%" cellspacing="0">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Name</th>
                        <th>SKU</th>
                        <th>Barcode</th>
                        <th>Category</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Location</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $stmt = $pdo->query("SELECT * FROM inventory ORDER BY created_at DESC");
                    while ($row = $stmt->fetch()):
                    ?>
                    <tr>
                        <td class="text-center">
                            <?php if ($row['image_path']): ?>
                                <img src="<?php echo htmlspecialchars($row['image_path']); ?>" alt="Img" style="height: 50px; width: 50px; object-fit: cover;">
                            <?php else: ?>
                                <i class="fas fa-box fa-2x text-secondary"></i>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo htmlspecialchars($row['sku']); ?></td>
                        <td style="min-width: 180px;">
                            <div class="d-flex flex-column gap-1">
                                <svg class="inventory-sku-barcode" data-value="<?php echo htmlspecialchars($row['sku']); ?>" data-name="<?php echo htmlspecialchars($row['name']); ?>"></svg>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="printBarcodeFromRow(this)"><i class="fas fa-print"></i></button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="downloadBarcodeFromRow(this)"><i class="fas fa-download"></i></button>
                                </div>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($row['category']); ?></td>
                        <td>
                            <span class="badge <?php echo $row['quantity'] <= $row['low_stock_threshold'] ? 'bg-danger' : 'bg-success'; ?>">
                                <?php echo $row['quantity']; ?>
                            </span>
                        </td>
                        <td><?php echo number_format($row['unit_price'], 2); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td>
                            <a href="edit_item.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-info text-white"><i class="fas fa-edit"></i></a>
                            <a href="delete_item.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?');"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
<script>
(function () {
    function renderInventoryBarcodes() {
        if (typeof JsBarcode !== 'function') return;
        document.querySelectorAll('svg.inventory-sku-barcode').forEach(function (el) {
            var value = (el.getAttribute('data-value') || '').trim();
            if (!value) return;
            try {
                JsBarcode(el, value, {
                    format: 'CODE128',
                    height: 36,
                    margin: 0,
                    displayValue: true,
                    fontSize: 12
                });
            } catch (e) {
            }
        });
    }

    function serializeSvg(svgEl) {
        var clone = svgEl.cloneNode(true);
        if (!clone.getAttribute('xmlns')) {
            clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        }
        var serializer = new XMLSerializer();
        return serializer.serializeToString(clone);
    }

    function downloadBlob(filename, blob) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 500);
    }

    function safeFilename(s) {
        return (s || '').toString().replace(/[^A-Za-z0-9_-]+/g, '_').replace(/^_+|_+$/g, '') || 'barcode';
    }

    function getSvgSize(svg) {
        var w = parseFloat(svg.getAttribute('width') || '0') || 0;
        var h = parseFloat(svg.getAttribute('height') || '0') || 0;
        if (w > 0 && h > 0) return { w: w, h: h };
        try {
            var bb = svg.getBBox();
            if (bb && bb.width && bb.height) return { w: bb.width, h: bb.height };
        } catch (e) {
        }
        return { w: 320, h: 90 };
    }

    function svgToPngBlob(svg, scale, cb) {
        var svgText = serializeSvg(svg);
        var svgBlob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(svgBlob);
        var img = new Image();
        img.onload = function () {
            try {
                var size = getSvgSize(svg);
                var s = typeof scale === 'number' && scale > 0 ? scale : 3;
                var canvas = document.createElement('canvas');
                canvas.width = Math.ceil(size.w * s);
                canvas.height = Math.ceil(size.h * s);
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                if (canvas.toBlob) {
                    canvas.toBlob(function (blob) {
                        URL.revokeObjectURL(url);
                        cb(blob);
                    }, 'image/png');
                } else {
                    var dataUrl = canvas.toDataURL('image/png');
                    var b = dataURLToBlob(dataUrl);
                    URL.revokeObjectURL(url);
                    cb(b);
                }
            } catch (e) {
                URL.revokeObjectURL(url);
                cb(null);
            }
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            cb(null);
        };
        img.src = url;
    }

    function svgToPngBlobInBox(svg, targetW, targetH, cb) {
        var svgText = serializeSvg(svg);
        var svgBlob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(svgBlob);
        var img = new Image();
        img.onload = function () {
            try {
                var canvas = document.createElement('canvas');
                canvas.width = Math.max(1, parseInt(targetW, 10) || 400);
                canvas.height = Math.max(1, parseInt(targetH, 10) || 200);
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);

                var size = getSvgSize(svg);
                var padding = Math.round(canvas.width * 0.05);
                var availW = canvas.width - padding * 2;
                var availH = canvas.height - padding * 2;
                var scale = Math.min(availW / size.w, availH / size.h);
                var drawW = Math.floor(size.w * scale);
                var drawH = Math.floor(size.h * scale);
                var x = Math.floor((canvas.width - drawW) / 2);
                var y = Math.floor((canvas.height - drawH) / 2);

                ctx.drawImage(img, x, y, drawW, drawH);

                if (canvas.toBlob) {
                    canvas.toBlob(function (blob) {
                        URL.revokeObjectURL(url);
                        cb(blob);
                    }, 'image/png');
                } else {
                    var dataUrl = canvas.toDataURL('image/png');
                    var b = dataURLToBlob(dataUrl);
                    URL.revokeObjectURL(url);
                    cb(b);
                }
            } catch (e) {
                URL.revokeObjectURL(url);
                cb(null);
            }
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            cb(null);
        };
        img.src = url;
    }

    function svgToPngBlobInBoxRotated(svg, targetW, targetH, rotateDegrees, cb) {
        var svgText = serializeSvg(svg);
        var svgBlob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(svgBlob);
        var img = new Image();
        img.onload = function () {
            try {
                var canvas = document.createElement('canvas');
                canvas.width = Math.max(1, parseInt(targetW, 10) || 200);
                canvas.height = Math.max(1, parseInt(targetH, 10) || 400);
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);

                var size = getSvgSize(svg);
                var deg = ((rotateDegrees || 0) % 360 + 360) % 360;
                var padding = Math.round(Math.min(canvas.width, canvas.height) * 0.05);
                var availW = canvas.width - padding * 2;
                var availH = canvas.height - padding * 2;

                var srcW = size.w;
                var srcH = size.h;
                var effW = (deg === 90 || deg === 270) ? srcH : srcW;
                var effH = (deg === 90 || deg === 270) ? srcW : srcH;

                var scale = Math.min(availW / effW, availH / effH);
                var drawW = Math.floor(srcW * scale);
                var drawH = Math.floor(srcH * scale);

                ctx.save();
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate(deg * Math.PI / 180);
                ctx.drawImage(img, -drawW / 2, -drawH / 2, drawW, drawH);
                ctx.restore();

                if (canvas.toBlob) {
                    canvas.toBlob(function (blob) {
                        URL.revokeObjectURL(url);
                        cb(blob);
                    }, 'image/png');
                } else {
                    var dataUrl = canvas.toDataURL('image/png');
                    var b = dataURLToBlob(dataUrl);
                    URL.revokeObjectURL(url);
                    cb(b);
                }
            } catch (e) {
                URL.revokeObjectURL(url);
                cb(null);
            }
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            cb(null);
        };
        img.src = url;
    }

    function dataURLToBlob(dataUrl) {
        var parts = dataUrl.split(',');
        var mime = (parts[0].match(/:(.*?);/) || [])[1] || 'image/png';
        var bstr = atob(parts[1] || '');
        var n = bstr.length;
        var u8arr = new Uint8Array(n);
        while (n--) {
            u8arr[n] = bstr.charCodeAt(n);
        }
        return new Blob([u8arr], { type: mime });
    }

    function svgTextToDataUrl(svgText) {
        try {
            var b64 = btoa(unescape(encodeURIComponent(svgText)));
            return 'data:image/svg+xml;base64,' + b64;
        } catch (e) {
            return null;
        }
    }

    function printHtml(html) {
        var iframe = document.createElement('iframe');
        iframe.style.position = 'fixed';
        iframe.style.right = '0';
        iframe.style.bottom = '0';
        iframe.style.width = '0';
        iframe.style.height = '0';
        iframe.style.border = '0';
        document.body.appendChild(iframe);
        var doc = iframe.contentWindow.document;
        doc.open();
        doc.write(html);
        doc.close();
        iframe.onload = function () {
            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            } catch (e) {
            }
            setTimeout(function () {
                iframe.remove();
            }, 800);
        };
    }

    function getPrintRotation() {
        var el = document.getElementById('printRotationSelect');
        var v = el ? el.value : null;
        if (!v) v = localStorage.getItem('barcodePrintRotation') || '0';
        var n = parseInt(v, 10);
        if (n === 90 || n === 270) return n;
        return 0;
    }

    function buildLabelHtmlSingle(title, nameHtml, imgSrc, rotation) {
        var rotateCss = '';
        if (rotation === 90) {
            rotateCss = '.rot{width:25mm;height:50mm;transform-origin:top left;transform:rotate(90deg) translateY(-25mm);}';
        } else if (rotation === 270) {
            rotateCss = '.rot{width:25mm;height:50mm;transform-origin:top left;transform:rotate(-90deg) translateX(-50mm);}';
        } else {
            rotateCss = '.rot{width:50mm;height:25mm;}';
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + title.replace(/</g, '&lt;') + '</title>'
            + '<style>'
            + '@page{size:50mm 25mm;margin:0;}'
            + 'html,body{margin:0;padding:0;width:50mm;height:25mm;}'
            + 'body{font-family:Arial,sans-serif;}'
            + '.page{width:50mm;height:25mm;overflow:hidden;}'
            + rotateCss
            + '.inner{width:50mm;height:25mm;display:flex;flex-direction:column;align-items:center;justify-content:center;box-sizing:border-box;padding:3mm;overflow:hidden;}'
            + '.name{font-size:8pt;line-height:1.1;margin:0 0 1mm;text-align:center;max-width:44mm;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}'
            + 'img.barcode{width:44mm;height:14mm;object-fit:contain;image-rendering:pixelated;}'
            + '</style>'
            + '</head><body>'
            + '<div class="page"><div class="rot"><div class="inner">'
            + (nameHtml ? '<p class="name">' + nameHtml + '</p>' : '')
            + '<img class="barcode" alt="Barcode" src="' + imgSrc + '">'
            + '</div></div></div>'
            + '</body></html>';
    }

    function buildLabelHtmlMany(entries, rotation) {
        var rotateCss = '';
        if (rotation === 90) {
            rotateCss = '.rot{width:25mm;height:50mm;transform-origin:top left;transform:rotate(90deg) translateY(-25mm);}';
        } else if (rotation === 270) {
            rotateCss = '.rot{width:25mm;height:50mm;transform-origin:top left;transform:rotate(-90deg) translateX(-50mm);}';
        } else {
            rotateCss = '.rot{width:50mm;height:25mm;}';
        }

        var safeJson = JSON.stringify(entries).replace(/</g, '\\u003c');
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Print Barcodes</title>'
            + '<style>'
            + '@page{size:50mm 25mm;margin:0;}'
            + 'html,body{margin:0;padding:0;}'
            + 'body{font-family:Arial,sans-serif;}'
            + '.page{width:50mm;height:25mm;overflow:hidden;page-break-after:always;}'
            + rotateCss
            + '.inner{width:50mm;height:25mm;display:flex;flex-direction:column;align-items:center;justify-content:center;box-sizing:border-box;padding:3mm;overflow:hidden;}'
            + '.name{font-size:8pt;line-height:1.1;margin:0 0 1mm;text-align:center;max-width:44mm;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}'
            + 'img.barcode{width:44mm;height:14mm;object-fit:contain;image-rendering:pixelated;}'
            + '</style>'
            + '</head><body>'
            + '<div id="wrap"></div>'
            + '<script>(function(){var entries=' + safeJson + ';var wrap=document.getElementById("wrap");entries.forEach(function(e){var page=document.createElement("div");page.className="page";var rot=document.createElement("div");rot.className="rot";var inner=document.createElement("div");inner.className="inner";if(e.name){var p=document.createElement("p");p.className="name";p.textContent=e.name;inner.appendChild(p);}var img=new Image();img.className="barcode";img.alt="Barcode";img.src=e.svgUrl;inner.appendChild(img);rot.appendChild(inner);page.appendChild(rot);wrap.appendChild(page);});})();<\/script>'
            + '</body></html>';
    }

    window.downloadBarcodeFromRow = function (btn) {
        var cell = btn.closest('td');
        if (!cell) return;
        var svg = cell.querySelector('svg.inventory-sku-barcode');
        if (!svg) return;
        var value = (svg.getAttribute('data-value') || '').trim();
        var name = (svg.getAttribute('data-name') || '').trim();
        if (!value) return;
        var rotation = getPrintRotation();
        if (rotation === 90 || rotation === 270) {
            svgToPngBlobInBoxRotated(svg, 400, 200, rotation, function (blob) {
                if (!blob) return;
                downloadBlob(safeFilename(name || value) + '-' + safeFilename(value) + '.png', blob);
            });
        } else {
            svgToPngBlobInBox(svg, 400, 200, function (blob) {
                if (!blob) return;
                downloadBlob(safeFilename(name || value) + '-' + safeFilename(value) + '.png', blob);
            });
        }
    };

    window.printBarcodeFromRow = function (btn) {
        var cell = btn.closest('td');
        if (!cell) return;
        var svg = cell.querySelector('svg.inventory-sku-barcode');
        if (!svg) return;
        var value = (svg.getAttribute('data-value') || '').trim();
        var name = (svg.getAttribute('data-name') || '').trim();
        if (!value) return;
        var svgText = serializeSvg(svg);
        var svgUrl = svgTextToDataUrl(svgText);
        if (!svgUrl) return;
        var title = (name ? name + ' - ' : '') + value;
        var rotation = getPrintRotation();
        var nameHtml = name ? name.replace(/</g, '&lt;') : '';
        var html = buildLabelHtmlSingle(title, nameHtml, svgUrl, rotation);
        printHtml(html);
    };

    function printAllVisibleBarcodes() {
        var svgs = Array.prototype.slice.call(document.querySelectorAll('svg.inventory-sku-barcode'));
        var entries = svgs.map(function (svg) {
            var value = (svg.getAttribute('data-value') || '').trim();
            if (!value) return null;
            var name = (svg.getAttribute('data-name') || '').trim();
            var svgText = serializeSvg(svg);
            var svgUrl = svgTextToDataUrl(svgText);
            if (!svgUrl) return null;
            return { value: value, name: name, svgUrl: svgUrl };
        }).filter(function (e) { return !!e; });
        if (!entries.length) return;
        var rotation = getPrintRotation();
        var html = buildLabelHtmlMany(entries, rotation);
        printHtml(html);
    }

    function hookDataTableDraw() {
        if (!window.jQuery || !jQuery.fn || !jQuery.fn.dataTable) return;
        if (!jQuery.fn.dataTable.isDataTable('.datatable')) return;
        var dt = jQuery('.datatable').DataTable();
        dt.off('draw.inventoryBarcode').on('draw.inventoryBarcode', function () {
            renderInventoryBarcodes();
        });
    }

    window.addEventListener('load', function () {
        renderInventoryBarcodes();
        hookDataTableDraw();
        var rotSel = document.getElementById('printRotationSelect');
        if (rotSel) {
            var saved = localStorage.getItem('barcodePrintRotation') || '0';
            rotSel.value = saved;
            rotSel.addEventListener('change', function () {
                localStorage.setItem('barcodePrintRotation', rotSel.value);
            });
        }
        var btn = document.getElementById('printBarcodesBtn');
        if (btn) {
            btn.addEventListener('click', function () {
                printAllVisibleBarcodes();
            });
        }
        setTimeout(renderInventoryBarcodes, 200);
    });
})();
</script>

<?php include 'includes/footer.php'; ?>

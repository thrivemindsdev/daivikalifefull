'use client';

import { getSafeImageUrl } from '@/lib/image-optimizer';
import { productCategoryNames } from '@/lib/product-categories';

const COLUMNS = [
  ['Product Name', 34],
  ['Category', 24],
  ['Product Link', 44],
  ['Images Link', 60],
  ['Description', 60],
  ['MRP', 14],
  ['Selling Price', 14],
];

function resolveOrigin(origin) {
  if (origin) return String(origin).replace(/\/+$/, '');
  if (typeof window !== 'undefined' && window.location?.origin) {
    return window.location.origin.replace(/\/+$/, '');
  }
  return '';
}

function toAbsoluteUrl(raw, baseOrigin) {
  const safe = getSafeImageUrl(raw);
  if (!safe) return '';
  if (safe.startsWith('/') && baseOrigin) return `${baseOrigin}${safe}`;
  return safe;
}

export function formatProductCategories(product) {
  const seen = new Set();
  const names = [];
  for (const raw of productCategoryNames(product)) {
    const clean = String(raw || '').trim();
    const key = clean.toLowerCase();
    if (clean && !seen.has(key)) {
      seen.add(key);
      names.push(clean);
    }
  }
  return names.join(', ');
}

export function collectProductImageLinks(product, origin) {
  if (!product) return [];
  const baseOrigin = resolveOrigin(origin);
  const seen = new Set();
  const urls = [];

  const push = (item) => {
    const url = toAbsoluteUrl(item, baseOrigin);
    if (!url || seen.has(url)) return;
    seen.add(url);
    urls.push(url);
  };

  push(product.image);
  for (const img of Array.isArray(product.subImages) ? product.subImages : []) push(img);
  for (const img of Array.isArray(product.images) ? product.images : []) push(img);

  for (const list of [product.colors, product.textures, product.variants]) {
    if (!Array.isArray(list)) continue;
    for (const entry of list) {
      if (!entry) continue;
      if (typeof entry === 'string') {
        push(entry);
        continue;
      }
      push(entry.image);
      for (const img of Array.isArray(entry.images) ? entry.images : []) push(img);
    }
  }

  return urls;
}

export function buildProductLink(product, origin) {
  const id = product?._id || product?.id;
  if (!id) return '';
  const baseOrigin = resolveOrigin(origin);
  const path = `/product/${encodeURIComponent(String(id))}`;
  return baseOrigin ? `${baseOrigin}${path}` : path;
}

function toNumberOrBlank(value) {
  if (value === null || value === undefined || value === '') return '';
  const num = Number(value);
  return Number.isFinite(num) ? num : '';
}

export function productToExcelRow(product, origin) {
  const productLink = buildProductLink(product, origin);
  const images = collectProductImageLinks(product, origin);
  const mrp = toNumberOrBlank(product?.mrp);
  const price = toNumberOrBlank(product?.price);
  const description = String(product?.description || product?.shortDescription || '').trim();

  return {
    name: String(product?.name || '').trim(),
    category: formatProductCategories(product),
    productLink,
    imagesLink: images.join(', '),
    description,
    mrp,
    price,
  };
}

export async function buildProductsWorkbook(products, options = {}) {
  const { default: ExcelJS } = await import('exceljs');
  const wb = new ExcelJS.Workbook();
  wb.creator = 'Daivika Admin';
  wb.created = new Date();

  const ws = wb.addWorksheet('Products');
  ws.columns = COLUMNS.map(([header, width]) => ({ header, width }));
  ws.views = [{ state: 'frozen', ySplit: 1 }];
  ws.autoFilter = { from: { row: 1, column: 1 }, to: { row: 1, column: COLUMNS.length } };

  const headerRow = ws.getRow(1);
  headerRow.height = 22;
  headerRow.eachCell((cell) => {
    cell.font = { bold: true, color: { argb: 'FFFFFFFF' } };
    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF360910' } };
    cell.alignment = { vertical: 'middle', horizontal: 'left' };
  });

  const list = Array.isArray(products) ? products : [];
  for (const product of list) {
    if (!product) continue;
    const rowData = productToExcelRow(product, options.origin);
    const isHttpLink = /^https?:\/\//i.test(rowData.productLink);

    const row = ws.addRow([
      rowData.name,
      rowData.category,
      isHttpLink ? { text: rowData.productLink, hyperlink: rowData.productLink } : rowData.productLink,
      rowData.imagesLink,
      rowData.description,
      rowData.mrp,
      rowData.price,
    ]);

    row.alignment = { vertical: 'top', wrapText: true };
    if (isHttpLink) {
      row.getCell(3).font = { color: { argb: 'FF1D4ED8' }, underline: true };
    }
    if (typeof rowData.mrp === 'number') {
      row.getCell(6).numFmt = Number.isInteger(rowData.mrp) ? '"₹"#,##0' : '"₹"#,##0.00';
      row.getCell(6).alignment = { vertical: 'top', horizontal: 'right' };
    }
    if (typeof rowData.price === 'number') {
      row.getCell(7).numFmt = Number.isInteger(rowData.price) ? '"₹"#,##0' : '"₹"#,##0.00';
      row.getCell(7).alignment = { vertical: 'top', horizontal: 'right' };
    }
  }

  return wb;
}

export async function exportProductsExcel(products, fileName = 'products', options = {}) {
  const wb = await buildProductsWorkbook(products, options);
  const buf = await wb.xlsx.writeBuffer();
  const url = URL.createObjectURL(
    new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
  );
  const link = document.createElement('a');
  link.href = url;
  link.download = `${fileName}-${new Date().toLocaleDateString('en-CA')}.xlsx`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 2000);
}

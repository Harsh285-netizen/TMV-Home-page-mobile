/*
 * Monthly Social Plan: slide renderer.
 * One template system for every static asset: cover / content / CTA slides,
 * single images (1080x1350), stories and reel covers (1080x1920).
 * Used by the page (previews and PNG export) and by scripts/render.mjs
 * (headless Chromium), so what you approve is exactly what gets exported.
 */
(function (root) {
  "use strict";

  var W = 1080;
  var SIZES = { feed: [1080, 1350], tall: [1080, 1920] };

  function sizeFor(post, slide) {
    var layout = (slide && slide.layout) || defaultLayout(post, 0, 1);
    if (layout === "story" || layout === "reelcover" || post.format === "story" || post.format === "reel") return SIZES.tall;
    return SIZES.feed;
  }

  function defaultLayout(post, index, total) {
    if (post.format === "story") return "story";
    if (post.format === "reel") return "reelcover";
    if (post.format === "single") return "single";
    if (index === 0) return "cover";
    if (index === total - 1) return "cta";
    return "content";
  }

  // ------------------------------------------------------------ colour utils
  function hexToRgb(hex) {
    var h = String(hex || "#000000").replace("#", "");
    if (h.length === 3) h = h.split("").map(function (c) { return c + c; }).join("");
    var n = parseInt(h, 16) || 0;
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  function lum(hex) {
    var c = hexToRgb(hex).map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function contrast(a, b) {
    var x = lum(a), y = lum(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  function readableOn(bg, preferred, alt) {
    if (contrast(bg, preferred) >= 4.5) return preferred;
    if (alt && contrast(bg, alt) >= 4.5) return alt;
    return lum(bg) > 0.4 ? "#1a1a1a" : "#ffffff";
  }
  function rgba(hex, a) {
    var c = hexToRgb(hex);
    return "rgba(" + c[0] + "," + c[1] + "," + c[2] + "," + a + ")";
  }
  function mix(a, b, t) {
    var x = hexToRgb(a), y = hexToRgb(b);
    var r = x.map(function (v, i) { return Math.round(v + (y[i] - v) * t); });
    return "#" + r.map(function (v) { return v.toString(16).padStart(2, "0"); }).join("");
  }

  // ------------------------------------------------------------ seeded random
  function seeded(str) {
    var h = 2166136261;
    for (var i = 0; i < str.length; i++) { h ^= str.charCodeAt(i); h = Math.imul(h, 16777619); }
    return function () {
      h += 0x6d2b79f5;
      var t = h;
      t = Math.imul(t ^ (t >>> 15), t | 1);
      t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }

  // ------------------------------------------------------------ text helpers
  function font(weight, size, family, fallback) {
    return weight + " " + Math.round(size) + "px \"" + family + "\", " + (fallback || "Georgia, serif");
  }
  function wrap(ctx, text, maxWidth) {
    var out = [];
    String(text || "").split("\n").forEach(function (para) {
      var words = para.split(/\s+/).filter(Boolean);
      if (!words.length) { out.push(""); return; }
      var line = words[0];
      for (var i = 1; i < words.length; i++) {
        var test = line + " " + words[i];
        if (ctx.measureText(test).width <= maxWidth) line = test;
        else { out.push(line); line = words[i]; }
      }
      out.push(line);
    });
    return out;
  }
  // Fits text into maxLines by shrinking from size down to minSize.
  function fit(ctx, text, opts) {
    var size = opts.size;
    var lines;
    while (true) {
      ctx.font = font(opts.weight || "400", size, opts.family, opts.fallback);
      lines = wrap(ctx, text, opts.width);
      if (lines.length <= opts.maxLines || size <= opts.minSize) break;
      size -= 4;
    }
    if (lines.length > opts.maxLines) {
      lines = lines.slice(0, opts.maxLines);
      var last = lines[lines.length - 1];
      while (ctx.measureText(last + "…").width > opts.width && last.length > 1) last = last.slice(0, -1);
      lines[lines.length - 1] = last + "…";
    }
    return { lines: lines, size: size, lineHeight: size * (opts.leading || 1.12) };
  }
  function drawLines(ctx, block, x, y, align) {
    ctx.textAlign = align || "left";
    ctx.textBaseline = "alphabetic";
    block.lines.forEach(function (l, i) { ctx.fillText(l, x, y + i * block.lineHeight); });
    return y + block.lines.length * block.lineHeight;
  }
  function spaced(ctx, text, x, y, spacing, align) {
    // letter-spaced uppercase label
    var chars = String(text).toUpperCase().split("");
    var widths = chars.map(function (c) { return ctx.measureText(c).width; });
    var total = widths.reduce(function (a, b) { return a + b; }, 0) + spacing * (chars.length - 1);
    var cx = align === "center" ? x - total / 2 : align === "right" ? x - total : x;
    ctx.textAlign = "left";
    chars.forEach(function (c, i) { ctx.fillText(c, cx, y); cx += widths[i] + spacing; });
    return total;
  }

  function splitText(text) {
    var parts = String(text || "").split("\n");
    return { heading: parts[0] || "", body: parts.slice(1).join("\n").trim() };
  }

  // ------------------------------------------------------------ backgrounds
  function coverImage(ctx, img, w, h) {
    var iw = img.naturalWidth || img.width, ih = img.naturalHeight || img.height;
    if (!iw || !ih) return;
    var s = Math.max(w / iw, h / ih);
    var dw = iw * s, dh = ih * s;
    ctx.drawImage(img, (w - dw) / 2, (h - dh) / 2, dw, dh);
  }

  function artwork(ctx, w, h, colors, seedStr, variant) {
    var r = seeded(seedStr);
    var bg = colors.background;
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, w, h);
    if (variant === "cta") {
      ctx.fillStyle = colors.primary;
      ctx.fillRect(0, 0, w, h);
      ctx.fillStyle = rgba(colors.accent, 0.9);
      ctx.beginPath();
      ctx.arc(w * 0.82, h * 0.2, w * 0.2, 0, Math.PI * 2);
      ctx.fill();
      ctx.strokeStyle = rgba(colors.background, 0.25);
      ctx.lineWidth = 3;
      for (var k = 0; k < 4; k++) {
        ctx.beginPath();
        ctx.arc(w * 0.82, h * 0.2, w * (0.26 + k * 0.07), 0, Math.PI * 2);
        ctx.stroke();
      }
      return;
    }
    if (variant === "content") {
      // quiet: paper grain + one soft corner shape
      ctx.fillStyle = mix(bg, colors.secondary, 0.08);
      ctx.fillRect(0, 0, w, h);
      ctx.fillStyle = rgba(colors.secondary, 0.14);
      ctx.beginPath();
      ctx.arc(w * (0.9 + r() * 0.1), h * (0.9 + r() * 0.08), w * 0.42, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = rgba(colors.accent, 0.5);
      ctx.beginPath();
      ctx.arc(w * 0.88, h * 0.12, 18, 0, Math.PI * 2);
      ctx.fill();
      return;
    }
    // cover / single / story / reelcover: dusk scene with a glowing sun-diya
    var g = ctx.createLinearGradient(0, 0, 0, h);
    g.addColorStop(0, mix(bg, colors.accent, 0.18));
    g.addColorStop(0.62, bg);
    g.addColorStop(1, mix(bg, colors.primary, 0.12));
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, w, h);
    var cx = w * (0.62 + r() * 0.22), cy = h * (0.2 + r() * 0.12), rad = w * (0.17 + r() * 0.08);
    var glow = ctx.createRadialGradient(cx, cy, rad * 0.2, cx, cy, rad * 2.4);
    glow.addColorStop(0, rgba(colors.accent, 0.55));
    glow.addColorStop(1, rgba(colors.accent, 0));
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = colors.primary;
    ctx.beginPath();
    ctx.arc(cx, cy, rad, 0, Math.PI * 2);
    ctx.fill();
    // flame on the "diya"
    ctx.fillStyle = colors.accent;
    ctx.beginPath();
    ctx.moveTo(cx, cy - rad * 0.55);
    ctx.quadraticCurveTo(cx + rad * 0.22, cy - rad * 0.1, cx, cy + rad * 0.15);
    ctx.quadraticCurveTo(cx - rad * 0.22, cy - rad * 0.1, cx, cy - rad * 0.55);
    ctx.fill();
    // layered hills
    var base = h * (variant === "story" || variant === "reelcover" ? 0.5 : 0.46);
    [colors.secondary, mix(colors.secondary, colors.text, 0.35)].forEach(function (col, i) {
      ctx.fillStyle = rgba(col, i ? 0.5 : 0.28);
      ctx.beginPath();
      ctx.moveTo(0, base + i * 50);
      for (var x = 0; x <= w; x += w / 6) ctx.lineTo(x, base + i * 50 + Math.sin(x / w * Math.PI * (2 + i) + r() * 2) * 34);
      ctx.lineTo(w, h);
      ctx.lineTo(0, h);
      ctx.closePath();
      ctx.fill();
    });
    // dots
    ctx.fillStyle = rgba(colors.text, 0.12);
    for (var d = 0; d < 26; d++) {
      ctx.beginPath();
      ctx.arc(r() * w, r() * h * 0.4, 2 + r() * 3, 0, Math.PI * 2);
      ctx.fill();
    }
    // lower panel for text legibility
    ctx.fillStyle = rgba(bg, 0.86);
    ctx.fillRect(0, base + 70, w, h - base - 70);
  }

  function scrim(ctx, w, h, color) {
    var g = ctx.createLinearGradient(0, h * 0.35, 0, h);
    g.addColorStop(0, rgba(color, 0));
    g.addColorStop(1, rgba(color, 0.88));
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, w, h);
  }

  function monogram(ctx, name, x, y, size, colors, fonts) {
    ctx.fillStyle = colors.primary;
    ctx.beginPath();
    ctx.arc(x + size / 2, y + size / 2, size / 2, 0, Math.PI * 2);
    ctx.fill();
    var initials = String(name || "?").split(/[\s&]+/).filter(Boolean).slice(0, 2).map(function (s) { return s[0]; }).join("").toUpperCase();
    ctx.fillStyle = readableOn(colors.primary, colors.background);
    ctx.font = font("400", size * 0.42, fonts.heading);
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(initials, x + size / 2, y + size / 2 + 2);
    ctx.textBaseline = "alphabetic";
  }

  function bookmark(ctx, x, y, s, color) {
    ctx.strokeStyle = color;
    ctx.lineWidth = s * 0.1;
    ctx.lineJoin = "round";
    ctx.beginPath();
    ctx.moveTo(x, y);
    ctx.lineTo(x + s * 0.7, y);
    ctx.lineTo(x + s * 0.7, y + s);
    ctx.lineTo(x + s * 0.35, y + s * 0.72);
    ctx.lineTo(x, y + s);
    ctx.closePath();
    ctx.stroke();
  }

  /**
   * Draws one slide. ctx must be sized to the target (e.g. 1080x1350 or a
   * scaled thumbnail with the same ratio).
   * opts: {post, slide, index, total, client, image (drawable|null), logo (drawable|null)}
   */
  function draw(ctx, opts) {
    var post = opts.post, slide = opts.slide || { text: post.title, order: 1 };
    var client = opts.client || {};
    var kit = client.brandKit || {};
    var colors = Object.assign({ primary: "#3B1A6B", secondary: "#6B5B95", background: "#F7EFE8", text: "#221A2E", accent: "#E8A13A" }, kit.colors || {});
    var fonts = Object.assign({ heading: "Fraunces", body: "Inter" }, kit.fonts || {});
    var total = opts.total || 1, index = opts.index || 0;
    var layout = slide.layout || defaultLayout(post, index, total);
    var size = (layout === "story" || layout === "reelcover") ? SIZES.tall : SIZES.feed;
    var cw = ctx.canvas.width, ch = ctx.canvas.height;
    var w = size[0], h = size[1];
    ctx.save();
    ctx.scale(cw / w, ch / h);
    ctx.clearRect(0, 0, w, h);

    var hasImage = !!opts.image;
    var variant = layout === "cta" ? "cta" : layout === "content" ? "content" : layout;
    if (hasImage) {
      ctx.fillStyle = colors.text;
      ctx.fillRect(0, 0, w, h);
      coverImage(ctx, opts.image, w, h);
      scrim(ctx, w, h, layout === "cta" ? colors.primary : "#000000");
    } else {
      artwork(ctx, w, h, colors, (post.id || "") + ":" + (slide.order || index), variant);
    }

    var surface = hasImage ? "#111111" : variant === "cta" ? colors.primary : colors.background;
    var ink = hasImage ? "#FFFFFF" : readableOn(surface, colors.text, colors.background);
    var softInk = hasImage ? "rgba(255,255,255,0.85)" : rgba(ink, 0.78);
    var labelInk = hasImage ? "#FFFFFF" : variant === "cta" ? readableOn(colors.primary, colors.accent, colors.background) : readableOn(surface, colors.primary, colors.text);
    var parts = splitText(slide.text);
    var M = 96; // outer margin
    var tall = h > 1400;
    var safeTop = tall ? 260 : M, safeBottom = tall ? h - 380 : h - M;
    var handle = client.handle || "";

    // top row: pillar label + counter
    ctx.fillStyle = labelInk;
    ctx.font = font("600", 26, fonts.body, "Inter, Arial, sans-serif");
    if (layout !== "content" && layout !== "cta") spaced(ctx, post.pillar || "", M, safeTop + 6, 5);
    if (total > 1) {
      ctx.font = font("500", 28, fonts.body, "Inter, Arial, sans-serif");
      ctx.textAlign = "right";
      ctx.fillStyle = softInk;
      ctx.fillText((index + 1) + " / " + total, w - M, safeTop + 6);
    }

    var textWidth = w - M * 2;
    if (layout === "content") {
      // big index number, heading, body
      ctx.fillStyle = rgba(colors.primary, hasImage ? 0.0 : 0.9);
      ctx.font = font("400", 170, fonts.heading);
      ctx.textAlign = "left";
      // a heading that starts "3. " or "3) " gives the big number itself, so it isn't shown twice
      var numM = parts.heading.match(/^(\d{1,2})[.)]\s+/);
      var bigNum = numM ? numM[1] : String(index);
      if (numM) parts.heading = parts.heading.slice(numM[0].length);
      if (!hasImage) ctx.fillText(bigNum.padStart(2, "0"), M - 6, safeTop + 190);
      ctx.fillStyle = ink;
      var hb = fit(ctx, parts.heading, { size: 84, minSize: 52, maxLines: 4, width: textWidth, family: fonts.heading, leading: 1.08 });
      var by = hasImage ? h - 520 : safeTop + 360;
      var yy = drawLines(ctx, hb, M, by);
      ctx.fillStyle = softInk;
      var bb = fit(ctx, parts.body, { size: 44, minSize: 30, maxLines: 7, width: textWidth, family: fonts.body, fallback: "Inter, Arial, sans-serif", weight: "400", leading: 1.4 });
      drawLines(ctx, bb, M, yy + 40);
    } else if (layout === "cta") {
      ctx.fillStyle = hasImage ? "#FFFFFF" : readableOn(colors.primary, colors.background);
      var ch2 = fit(ctx, parts.heading, { size: 104, minSize: 60, maxLines: 4, width: textWidth - 60, family: fonts.heading, leading: 1.05 });
      var startY = h * 0.48;
      var after = drawLines(ctx, ch2, M, startY);
      ctx.fillStyle = hasImage ? "rgba(255,255,255,0.88)" : rgba(readableOn(colors.primary, colors.background), 0.86);
      var cb = fit(ctx, parts.body, { size: 44, minSize: 30, maxLines: 5, width: textWidth, family: fonts.body, fallback: "Inter, Arial, sans-serif", leading: 1.4 });
      drawLines(ctx, cb, M, after + 36);
      bookmark(ctx, M, safeBottom - 130, 70, hasImage ? "#FFFFFF" : readableOn(colors.primary, colors.background));
    } else {
      // cover, single, story, reelcover
      var centered = layout === "story" || layout === "reelcover";
      var align = centered ? "center" : "left";
      var x = centered ? w / 2 : M;
      ctx.fillStyle = ink;
      var headSize = centered ? 120 : layout === "single" ? 100 : 112;
      var hb2 = fit(ctx, parts.heading, { size: headSize, minSize: 56, maxLines: 4, width: textWidth, family: fonts.heading, leading: 1.04 });
      ctx.font = font("400", hb2.size, fonts.heading);
      var bodyFit = fit(ctx, parts.body, { size: centered ? 48 : 42, minSize: 28, maxLines: centered ? 5 : 4, width: textWidth, family: fonts.body, fallback: "Inter, Arial, sans-serif", leading: 1.38 });
      var blockH = hb2.lines.length * hb2.lineHeight + (parts.body ? 36 + bodyFit.lines.length * bodyFit.lineHeight : 0);
      // keep the text block clear of the footer row (logo + handle)
      var textBottom = tall ? h - 420 : h - M - 120;
      var top = textBottom - blockH;
      if (top < safeTop + 60) top = safeTop + 60;
      ctx.fillStyle = ink;
      ctx.font = font("400", hb2.size, fonts.heading);
      var end = drawLines(ctx, hb2, x, top + hb2.size, align);
      if (parts.body) {
        ctx.fillStyle = softInk;
        ctx.font = font("400", bodyFit.size, fonts.body, "Inter, Arial, sans-serif");
        drawLines(ctx, bodyFit, x, end + 30, align);
      }
      if (layout === "cover" && total > 1) {
        // swipe cue
        ctx.strokeStyle = labelInk;
        ctx.lineWidth = 5;
        ctx.beginPath();
        ctx.moveTo(w - M - 90, safeBottom - 10);
        ctx.lineTo(w - M, safeBottom - 10);
        ctx.moveTo(w - M - 24, safeBottom - 30);
        ctx.lineTo(w - M, safeBottom - 10);
        ctx.lineTo(w - M - 24, safeBottom + 10);
        ctx.stroke();
      }
      if (layout === "reelcover") {
        // play glyph in the safe zone
        ctx.fillStyle = rgba(ink, 0.9);
        ctx.beginPath();
        ctx.arc(w / 2, top - 120, 54, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = hasImage ? "#111" : surface;
        ctx.beginPath();
        ctx.moveTo(w / 2 - 16, top - 146);
        ctx.lineTo(w / 2 + 26, top - 120);
        ctx.lineTo(w / 2 - 16, top - 94);
        ctx.closePath();
        ctx.fill();
      }
    }

    // footer: logo + handle
    var fy = tall ? h - 300 : h - M + 10;
    var logoSize = 58;
    if (layout !== "story") {
      if (opts.logo) {
        ctx.save();
        ctx.beginPath();
        ctx.arc(M + logoSize / 2, fy - logoSize / 2 - 4, logoSize / 2, 0, Math.PI * 2);
        ctx.clip();
        var lw = opts.logo.naturalWidth || opts.logo.width, lh = opts.logo.naturalHeight || opts.logo.height;
        var ls = Math.max(logoSize / lw, logoSize / lh);
        ctx.drawImage(opts.logo, M + (logoSize - lw * ls) / 2, fy - logoSize - 4 + (logoSize - lh * ls) / 2, lw * ls, lh * ls);
        ctx.restore();
      } else {
        monogram(ctx, client.name, M, fy - logoSize - 4, logoSize, colors, fonts);
      }
      ctx.fillStyle = layout === "cta" && !hasImage ? rgba(readableOn(colors.primary, colors.background), 0.9) : softInk;
      ctx.font = font("500", 28, fonts.body, "Inter, Arial, sans-serif");
      ctx.textAlign = "left";
      ctx.fillText(handle, M + logoSize + 20, fy - logoSize / 2 + 6);
    }
    ctx.restore();
    return { width: w, height: h, layout: layout };
  }

  var api = { draw: draw, sizeFor: sizeFor, defaultLayout: defaultLayout, SIZES: SIZES, readableOn: readableOn, contrast: contrast, splitText: splitText };
  if (typeof module === "object" && module.exports) module.exports = api;
  root.SlideRenderer = api;
})(typeof window !== "undefined" ? window : globalThis);

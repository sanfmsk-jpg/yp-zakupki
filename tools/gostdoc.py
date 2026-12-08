"""Мини-библиотека оформления отчётов по ГОСТу на python-docx.

Поля 30/15/20/20 мм, Times New Roman 14, интервал 1,5, абзацный отступ 1,25 см, выравнивание по ширине,
списки с отступом 1,25 см и табуляцией 1,75 см (настоящая нумерация Word), подписи рисунков и таблиц с полями SEQ.
"""
import re
from docx import Document
from docx.shared import Pt, Cm, RGBColor, Twips
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.style import WD_STYLE_TYPE
from docx.oxml.ns import qn
from docx.oxml import OxmlElement, parse_xml

FONT = "Times New Roman"
W = "http://schemas.openxmlformats.org/wordprocessingml/2006/main"


def _fonts(rpr, name=FONT):
    rf = rpr.find(qn("w:rFonts"))
    if rf is None:
        rf = OxmlElement("w:rFonts")
        rpr.insert(0, rf)
    for a in list(rf.attrib):
        del rf.attrib[a]
    for a in ("ascii", "hAnsi", "eastAsia", "cs"):
        rf.set(qn("w:" + a), name)


def fix_style(style, size, bold=False, italic=False, name=FONT):
    f = style.font
    f.name = name
    f.size = Pt(size)
    f.bold = bold
    f.italic = italic
    f.color.rgb = RGBColor(0, 0, 0)
    rpr = style.element.get_or_add_rPr()
    _fonts(rpr, name)
    col = rpr.find(qn("w:color"))
    if col is not None:
        for a in ("themeColor", "themeShade", "themeTint"):
            if col.get(qn("w:" + a)) is not None:
                del col.attrib[qn("w:" + a)]


def new_document():
    d = Document()
    s = d.sections[0]
    s.page_width, s.page_height = Cm(21.0), Cm(29.7)
    s.left_margin, s.right_margin, s.top_margin, s.bottom_margin = Cm(3), Cm(1.5), Cm(2), Cm(2)
    s.footer_distance = Cm(1.0)
    st = d.styles
    # язык по умолчанию
    rpd = st.element.find(qn("w:docDefaults")).find(qn("w:rPrDefault")).find(qn("w:rPr"))
    _fonts(rpd)
    lang = rpd.find(qn("w:lang"))
    if lang is None:
        lang = OxmlElement("w:lang")
        rpd.append(lang)
    lang.set(qn("w:val"), "ru-RU")
    lang.set(qn("w:eastAsia"), "ru-RU")
    n = st["Normal"]
    fix_style(n, 14)
    pf = n.paragraph_format
    pf.line_spacing = 1.5
    pf.space_before = pf.space_after = Pt(0)
    pf.first_line_indent = Cm(1.25)
    pf.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    pf.widow_control = True
    for name, size in (("Heading 1", 14), ("Heading 2", 14), ("Heading 3", 14)):
        h = st[name]
        fix_style(h, size, bold=True)
        hp = h.paragraph_format
        hp.line_spacing = 1.5
        hp.space_before = Pt(12 if name == "Heading 1" else 6)
        hp.space_after = Pt(6)
        hp.first_line_indent = Cm(1.25)
        hp.alignment = WD_ALIGN_PARAGRAPH.LEFT
        hp.keep_with_next = True
    c = st["Caption"]
    fix_style(c, 14)
    cp = c.paragraph_format
    cp.line_spacing = 1.0
    cp.first_line_indent = Cm(0)
    cp.space_before = Pt(6)
    cp.space_after = Pt(6)
    cp.alignment = WD_ALIGN_PARAGRAPH.LEFT
    for name, size, align, ls in (("Таблица", 12, WD_ALIGN_PARAGRAPH.LEFT, 1.0), ("Титул", 14, WD_ALIGN_PARAGRAPH.CENTER, 1.0),
                                  ("Листинг", 9, WD_ALIGN_PARAGRAPH.LEFT, 1.0)):
        s_ = st.add_style(name, WD_STYLE_TYPE.PARAGRAPH)
        s_.base_style = n
        fix_style(s_, size, name="Courier New" if name == "Листинг" else FONT)
        p_ = s_.paragraph_format
        p_.first_line_indent = Cm(0)
        p_.alignment = align
        p_.line_spacing = ls
        p_.space_before = p_.space_after = Pt(0)
    footer_style = st["Footer"]
    fix_style(footer_style, 12)
    return d


def fld(par, instr, cached="1", size=None):
    def r_(el):
        r = par.add_run()
        if size:
            r.font.size = Pt(size)
        r._r.append(el)
        return r
    b = OxmlElement("w:fldChar"); b.set(qn("w:fldCharType"), "begin"); r_(b)
    i = OxmlElement("w:instrText"); i.set(qn("xml:space"), "preserve"); i.text = f" {instr} "; r_(i)
    s = OxmlElement("w:fldChar"); s.set(qn("w:fldCharType"), "separate"); r_(s)
    t = par.add_run(cached)
    if size:
        t.font.size = Pt(size)
    e = OxmlElement("w:fldChar"); e.set(qn("w:fldCharType"), "end"); r_(e)


_inline = re.compile(r"(\*\*.+?\*\*|`.+?`)")


def runs(par, text, size=None, bold=False):
    for part in _inline.split(text):
        if not part:
            continue
        if part.startswith("**") and part.endswith("**"):
            r = par.add_run(part[2:-2]); r.bold = True
        elif part.startswith("`") and part.endswith("`"):
            r = par.add_run(part[1:-1]); r.font.name = "Courier New"
            r._r.get_or_add_rPr().find(qn("w:rFonts")).set(qn("w:eastAsia"), "Courier New")
            r.font.size = Pt((size or 14) - 2)
            if bold: r.bold = True
            continue
        else:
            r = par.add_run(part)
            if bold: r.bold = True
        if size:
            r.font.size = Pt(size)


class Doc:
    def __init__(self, reg=None):
        self.d = new_document()
        self.reg = reg or {}
        self.new_reg = {}
        self.cnt = {"tab": 0, "fig": 0, "lst": 0}
        self._appx = None
        self.acnt = {"tab": 0, "fig": 0, "lst": 0}
        self._nums = 0
        sec = self.d.sections[0]
        sec.different_first_page_header_footer = True
        fp = sec.footer.paragraphs[0]
        fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
        fp.paragraph_format.first_line_indent = Cm(0)
        fld(fp, "PAGE", "2", 12)

    @property
    def appx(self):
        return self._appx

    @appx.setter
    def appx(self, v):
        self._appx = v
        self.acnt = {"tab": 0, "fig": 0, "lst": 0}

    # --- ссылки на объекты: номера берутся из первого прохода
    def ref(self, kind, key):
        word = {"tab": "таблице", "fig": "рисунке", "lst": "листинге"}[kind]
        return f"{word} {self.reg.get(kind + ':' + key, '?')}"

    def Ref(self, kind, key):
        word = {"tab": "Таблица", "fig": "Рисунок", "lst": "Листинг"}[kind]
        return f"{word} {self.reg.get(kind + ':' + key, '?')}"

    def _label(self, kind, key):
        if self.appx:
            self.acnt[kind] += 1
            lab = f"{self.appx}.{self.acnt[kind]}"
        else:
            self.cnt[kind] += 1
            lab = str(self.cnt[kind])
        self.new_reg[kind + ":" + key] = lab
        return lab

    # --- текст
    def p(self, text, keep_next=False, indent=True, align=None, size=None, after=None, bold=False):
        par = self.d.add_paragraph()
        runs(par, text, size, bold)
        if not indent:
            par.paragraph_format.first_line_indent = Cm(0)
        if keep_next:
            par.paragraph_format.keep_with_next = True
        if align == "center":
            par.alignment = WD_ALIGN_PARAGRAPH.CENTER
        elif align == "left":
            par.alignment = WD_ALIGN_PARAGRAPH.LEFT
        if after is not None:
            par.paragraph_format.space_after = Pt(after)
        return par

    def h1(self, text, center=False, page_break=False):
        par = self.d.add_paragraph(text, style="Heading 1")
        if center:
            par.alignment = WD_ALIGN_PARAGRAPH.CENTER
            par.paragraph_format.first_line_indent = Cm(0)
        if page_break:
            par.paragraph_format.page_break_before = True
        return par

    def h2(self, text):
        return self.d.add_paragraph(text, style="Heading 2")

    def page_break(self):
        self.d.add_paragraph().add_run().add_break(WD_BREAK.PAGE)

    def spacer(self, pt=4):
        par = self.d.add_paragraph(style="Таблица")
        par.paragraph_format.space_after = Pt(0)
        r = par.add_run("")
        r.font.size = Pt(pt)
        pf = par.paragraph_format
        pf.line_spacing = Pt(pt)
        return par

    # --- списки (настоящая нумерация Word: отступ 1,25 см, табуляция 1,75 см)
    def _numbering(self):
        return self.d.part.numbering_part.element

    def _ensure_abstract(self):
        el = self._numbering()
        if getattr(self, "_abs", False):
            return
        self._abs = True
        for aid, fmt, text in ((900, "decimal", "%1)"), (901, "bullet", "–")):
            xml = (f'<w:abstractNum xmlns:w="{W}" w:abstractNumId="{aid}"><w:multiLevelType w:val="singleLevel"/>'
                   f'<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="{fmt}"/><w:lvlText w:val="{text}"/><w:lvlJc w:val="left"/>'
                   f'<w:pPr><w:tabs><w:tab w:val="num" w:pos="992"/></w:tabs><w:ind w:left="992" w:hanging="283"/></w:pPr>'
                   f'<w:rPr><w:rFonts w:ascii="{FONT}" w:hAnsi="{FONT}" w:eastAsia="{FONT}" w:cs="{FONT}"/></w:rPr></w:lvl></w:abstractNum>')
            node = parse_xml(xml)
            first_num = el.find(qn("w:num"))
            if first_num is not None:
                first_num.addprevious(node)
            else:
                el.append(node)

    def _list(self, items, aid, keep_last=False):
        self._ensure_abstract()
        self._nums += 1
        nid = 900 + self._nums
        el = self._numbering()
        el.append(parse_xml(f'<w:num xmlns:w="{W}" w:numId="{nid}"><w:abstractNumId w:val="{aid}"/>'
                            f'<w:lvlOverride w:ilvl="0"><w:startOverride w:val="1"/></w:lvlOverride></w:num>'))
        for k, text in enumerate(items):
            par = self.d.add_paragraph()
            runs(par, text)
            pf = par.paragraph_format
            pf.left_indent = Twips(992)
            pf.first_line_indent = Twips(-283)
            pf.tab_stops.add_tab_stop(Twips(992))
            ppr = par._p.get_or_add_pPr()
            npr = parse_xml(f'<w:numPr xmlns:w="{W}"><w:ilvl w:val="0"/><w:numId w:val="{nid}"/></w:numPr>')
            ppr.insert(1 if ppr.find(qn("w:pStyle")) is not None else 0, npr)

    def numbered(self, items):
        self._list(items, 900)

    def bullets(self, items):
        self._list(items, 901)

    # --- подписи
    def caption(self, kind, key, text, center=False):
        lab = self._label(kind, key)
        word = {"tab": "Таблица", "fig": "Рисунок", "lst": "Листинг"}[kind]
        par = self.d.add_paragraph(style="Caption")
        par.add_run(word + " ")
        if self.appx:
            par.add_run(f"{self.appx}.")
            fld(par, f"SEQ {word}{self.appx} \\* ARABIC", lab.split('.')[1])
        else:
            fld(par, f"SEQ {word} \\* ARABIC", lab)
        par.add_run(" – " + text)
        for r in par.runs:
            r.font.size = Pt(14)
        if center:
            par.alignment = WD_ALIGN_PARAGRAPH.CENTER
        if kind != "fig":
            par.paragraph_format.keep_with_next = True
        return par

    # --- рисунок
    def figure(self, key, path, width_cm, alt, caption):
        par = self.d.add_paragraph()
        par.alignment = WD_ALIGN_PARAGRAPH.CENTER
        pf = par.paragraph_format
        pf.first_line_indent = Cm(0)
        pf.keep_with_next = True
        pf.space_before = Pt(6)
        pf.line_spacing = 1.0
        run = par.add_run()
        pic = run.add_picture(path, width=Cm(width_cm))
        inline = pic._inline
        for a in ("distT", "distB", "distL", "distR"):
            inline.set(a, "0")
        inline.docPr.set("descr", alt)
        inline.docPr.set("title", alt)
        self.caption("fig", key, caption, center=True)

    # --- таблица
    def table(self, headers, rows, widths, align=None, size=12, keep=None, header_fill="D9D9D9"):
        n = len(headers)
        align = align or ["l"] * n
        t = self.d.add_table(rows=1, cols=n)
        t.style = "Table Grid"
        t.alignment = WD_TABLE_ALIGNMENT.CENTER
        t.autofit = False
        for i, wd in enumerate(widths):
            t.columns[i].width = Cm(wd)

        def fill(cell, text, i, bold=False, shade=None):
            cell.width = Cm(widths[i])
            par = cell.paragraphs[0]
            par.style = self.d.styles["Таблица"]
            runs(par, str(text), size, bold)
            par.alignment = {"l": WD_ALIGN_PARAGRAPH.LEFT, "c": WD_ALIGN_PARAGRAPH.CENTER, "r": WD_ALIGN_PARAGRAPH.RIGHT}[align[i]] if not bold else WD_ALIGN_PARAGRAPH.CENTER
            par.paragraph_format.space_before = par.paragraph_format.space_after = Pt(1)
            if shade:
                tcpr = cell._tc.get_or_add_tcPr()
                shd = OxmlElement("w:shd")
                shd.set(qn("w:val"), "clear"); shd.set(qn("w:color"), "auto"); shd.set(qn("w:fill"), shade)
                tcpr.append(shd)
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.TOP if not bold else WD_CELL_VERTICAL_ALIGNMENT.CENTER

        for i, h in enumerate(headers):
            fill(t.rows[0].cells[i], h, i, bold=True, shade=header_fill)
        trpr = t.rows[0]._tr.get_or_add_trPr()
        trpr.append(OxmlElement("w:cantSplit")); trpr.append(OxmlElement("w:tblHeader"))
        for r_i, row in enumerate(rows):
            cells = t.add_row().cells
            for i, v in enumerate(row):
                fill(cells[i], v, i)
            t.rows[-1]._tr.get_or_add_trPr().append(OxmlElement("w:cantSplit"))
        if keep is None:
            keep = len(rows) <= 10
        if keep:
            for row in t.rows[:-1]:
                for c in row.cells:
                    for p_ in c.paragraphs:
                        p_.paragraph_format.keep_with_next = True
        self.spacer(4)
        return t

    # --- листинг
    def listing(self, key, caption, code):
        self.caption("lst", key, caption)
        lines = code.strip("\n").split("\n")
        for k, line in enumerate(lines):
            par = self.d.add_paragraph(style="Листинг")
            r = par.add_run(line if line else " ")
            r.font.size = Pt(9)
            ppr = par._p.get_or_add_pPr()
            shd = OxmlElement("w:shd"); shd.set(qn("w:val"), "clear"); shd.set(qn("w:color"), "auto"); shd.set(qn("w:fill"), "F2F2F2")
            ppr.append(shd)
            par.paragraph_format.keep_together = True
            if k < len(lines) - 1 and len(lines) <= 30:
                par.paragraph_format.keep_with_next = True
        self.spacer(6)

    def title_line(self, text, bold=False, before=0, after=0, align="center", size=14):
        par = self.d.add_paragraph(style="Титул")
        r = par.add_run(text); r.bold = bold; r.font.size = Pt(size)
        par.alignment = {"center": WD_ALIGN_PARAGRAPH.CENTER, "left": WD_ALIGN_PARAGRAPH.LEFT}[align]
        par.paragraph_format.space_before = Pt(before)
        par.paragraph_format.space_after = Pt(after)
        return par

    def save(self, path, title, author="Передрий А. В."):
        cp = self.d.core_properties
        cp.title = title; cp.author = author; cp.comments = ""
        for z in self.d.settings.element.iter(qn("w:zoom")):
            z.set(qn("w:percent"), "100")
        self.d.save(path)

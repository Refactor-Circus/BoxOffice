import { S as e, u as t } from "./BoxOfficeStatusBadge-CANRCCE7.js";
import { UButton as n, UPagination as r, USkeleton as i } from "@refactor-circus/atrium/ui";
import { createBlock as a, createCommentVNode as o, createElementBlock as s, createVNode as c, defineComponent as l, openBlock as u, reactive as d, ref as f, renderSlot as p, shallowRef as m, unref as h, withCtx as g } from "vue";
import { AtriumNoAccess as _, AtriumState as v, atriumStatus as y } from "@refactor-circus/atrium";
import { useI18n as b } from "vue-i18n";
import { useRoute as x, useRouter as S } from "vue-router";
// src/components/BoxOfficeListFrame.vue?vue&type=script&setup=true&lang.ts
var C = {
	key: 3,
	class: "flex flex-col gap-4"
}, w = /* @__PURE__ */ l({
	__name: "BoxOfficeListFrame",
	props: {
		loaded: { type: Boolean },
		failed: { type: Boolean },
		forbidden: { type: Boolean },
		total: {},
		page: {},
		perPage: {},
		failedTitle: {}
	},
	emits: ["retry", "page"],
	setup(e, { emit: t }) {
		let l = t, { t: d } = b();
		return (t, f) => {
			let m = _, y = i, b = n, x = v, S = r;
			return e.forbidden ? (u(), a(m, { key: 0 })) : e.loaded ? e.failed ? (u(), a(x, {
				key: 2,
				kind: "error",
				title: e.failedTitle,
				"data-testid": "box-office-load-error"
			}, {
				default: g(() => [c(b, {
					size: "sm",
					variant: "outline",
					icon: "i-lucide-refresh-cw",
					label: h(d)("box-office.retry"),
					"data-testid": "box-office-retry",
					onClick: f[0] ||= (e) => l("retry")
				}, null, 8, ["label"])]),
				_: 1
			}, 8, ["title"])) : (u(), s("div", C, [p(t.$slots, "default"), e.total > e.perPage ? (u(), a(S, {
				key: 0,
				page: e.page,
				total: e.total,
				"items-per-page": e.perPage,
				class: "self-end",
				"data-testid": "box-office-pagination",
				"onUpdate:page": f[1] ||= (e) => l("page", e)
			}, null, 8, [
				"page",
				"total",
				"items-per-page"
			])) : o("", !0)])) : (u(), a(y, {
				key: 1,
				class: "h-32"
			}));
		};
	}
});
// src/components/useBoxOfficeList.ts
function T(e, t) {
	return typeof e == "string" ? typeof t == "boolean" ? e === "1" || e === "true" : e : t;
}
function E(n) {
	let r = n.syncQuery ? x() : null, i = n.syncQuery ? S() : null, a = e(), o = n.perPage ?? 25, s = Object.keys(n.filters), c = d(Object.fromEntries(s.map((e) => [e, T(r?.query[e], n.filters[e])]))), l = f({ ...c }), u = f(1), p = m([]), h = f(0), g = f(!1), _ = f(!1), v = f(!1);
	async function b() {
		if (!a) g.value = !0;
		else try {
			let e = t(await n.fetch(a, l.value, u.value, o));
			p.value = e.data, h.value = e.meta.total, _.value = !1, v.value = !1;
		} catch (e) {
			let t = y(e);
			v.value = t === 403, _.value = t !== 403, p.value = [], h.value = 0;
		} finally {
			g.value = !0;
		}
	}
	async function C() {
		if (l.value = { ...c }, u.value = 1, r && i) {
			let e = Object.fromEntries(Object.entries(r.query).filter(([e]) => !s.includes(e))), t = Object.fromEntries(s.filter((e) => l.value[e] !== "" && l.value[e] !== !1).map((e) => [e, l.value[e] === !0 ? "1" : String(l.value[e])]));
			await i.replace({ query: {
				...e,
				...t
			} });
		}
		await b();
	}
	async function w() {
		Object.assign(c, n.filters), await C();
	}
	async function E(e) {
		u.value = e, await b();
	}
	return {
		client: a,
		filters: c,
		applied: l,
		page: u,
		perPage: o,
		rows: p,
		total: h,
		loaded: g,
		failed: _,
		forbidden: v,
		load: b,
		applyFilters: C,
		resetFilters: w,
		goTo: E
	};
}
function D(e) {
	let t = e.trim();
	return t === "" ? void 0 : t;
}
export { E as n, w as r, D as t };

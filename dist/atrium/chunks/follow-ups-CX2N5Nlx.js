import { t as e } from "./BoxOfficeFollowUps-BPOtx3Pf.js";
import { UDashboardNavbar as t, UDashboardPanel as n } from "@refactor-circus/atrium/ui";
import { createBlock as r, createVNode as i, defineComponent as a, openBlock as o, unref as s, withCtx as c } from "vue";
import { AtriumIntegrationScreen as l, useHead as u } from "@refactor-circus/atrium";
import { useI18n as d } from "vue-i18n";
// src/pages/follow-ups.vue
var f = /* @__PURE__ */ a({
	__name: "follow-ups",
	setup(a) {
		let { t: f } = d();
		return u({ title: () => f("box-office.follow_ups.title") }), (a, u) => {
			let d = t, p = l, m = n;
			return o(), r(m, null, {
				header: c(() => [i(d, { title: s(f)("box-office.follow_ups.title") }, null, 8, ["title"])]),
				body: c(() => [i(p, { "screen-key": "box-office.follow-ups" }, {
					default: c(() => [i(e)]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { f as default };

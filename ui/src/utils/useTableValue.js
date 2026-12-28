import { useEffect, useState } from "react";

// Only table controls belong in the browser history. Never persist profile rows or session keys.
export default function useTableValue(name, initial) {
  const [value, setValue] = useState(() => {
    const saved = window.history.state?.lpTable?.[name];
    if (typeof initial === "number") return Number.isSafeInteger(saved) && saved > 0 ? saved : initial;
    return typeof saved === typeof initial ? saved : initial;
  });

  useEffect(() => {
    const state = window.history.state;
    if (!state?.lpRoute || (state.lpTable?.[name] ?? initial) === value) return;
    window.history.replaceState({
      ...state, lpTable: { ...state.lpTable, [name]: value },
    }, "");
  }, [name, value, initial]);

  return [value, setValue];
}
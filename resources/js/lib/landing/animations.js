import { gsap } from "gsap";
import { ScrollTrigger } from "gsap/ScrollTrigger";

// Adapted from the supplied website. Scope animations and dispose all triggers on Inertia navigation.
export function initializeLandingAnimations(root) {
    gsap.registerPlugin(ScrollTrigger);
    const byId = (id) => root.querySelector(`#${id}`);
    const controller = new AbortController();
    const context = gsap.context(() => {
        const mm = gsap.matchMedia();
        // 7A. Pinned Horizontal Scroll Filmstrip (#passos) — Registered FIRST so pin-spacer offsets downstream triggers cleanly
        const pinWrap = byId("horizontalPinWrap");
        const viewport = byId("horizontalViewport");
        const track = byId("horizontalTrack");
        const stepCards = root.querySelectorAll(".step-arch-card");
        const activeStepNum = byId("activeStepNum");
        const stepsProgressBar = byId("stepsProgressBar");
        const stepPrevBtn = byId("stepPrevBtn");
        const stepNextBtn = byId("stepNextBtn");
        let currentStepIdx = 0;

        function setActiveStepUI(idx) {
            currentStepIdx = Math.max(0, Math.min(stepCards.length - 1, idx));
            stepCards.forEach((c, i) =>
                c.classList.toggle("active", i === currentStepIdx),
            );
            const card = stepCards[currentStepIdx];
            if (card && activeStepNum) {
                activeStepNum.textContent = card.dataset.step || "01";
            }
            if (stepsProgressBar) {
                stepsProgressBar.style.width = `${((currentStepIdx + 1) / stepCards.length) * 100}%`;
            }
        }

        mm.add(
            "(min-width: 992px) and (prefers-reduced-motion: no-preference)",
            () => {
                if (!pinWrap || !viewport || !track) return;

                root.classList.add("has-pinned-steps");
                const getDist = () =>
                    Math.max(0, track.scrollWidth - viewport.clientWidth);

                const tween = gsap.to(track, {
                    x: () => -getDist(),
                    ease: "none",
                    scrollTrigger: {
                        trigger: pinWrap,
                        start: "center center",
                        end: () => `+=${Math.max(1000, getDist() * 1.4)}`,
                        pin: true,
                        scrub: 0.8,
                        invalidateOnRefresh: true,
                        refreshPriority: 1,
                        onUpdate: (self) => {
                            const idx = Math.min(
                                stepCards.length - 1,
                                Math.floor(self.progress * stepCards.length),
                            );
                            setActiveStepUI(idx);
                            if (stepsProgressBar) {
                                stepsProgressBar.style.width = `${Math.min(100, 25 + self.progress * 75)}%`;
                            }
                        },
                    },
                });

                const scrollToStep = (targetIdx) => {
                    const st = tween.scrollTrigger;
                    if (!st) return;
                    const clamped = Math.max(
                        0,
                        Math.min(stepCards.length - 1, targetIdx),
                    );
                    const ratio = clamped / (stepCards.length - 1);
                    const targetY = st.start + ratio * (st.end - st.start);
                    window.scrollTo({ top: targetY, behavior: "smooth" });
                };

                const onPrev = () => scrollToStep(currentStepIdx - 1);
                const onNext = () => scrollToStep(currentStepIdx + 1);

                if (stepPrevBtn) stepPrevBtn.addEventListener("click", onPrev);
                if (stepNextBtn) stepNextBtn.addEventListener("click", onNext);

                return () => {
                    root.classList.remove("has-pinned-steps");
                    if (tween && tween.scrollTrigger)
                        tween.scrollTrigger.kill();
                    if (stepPrevBtn)
                        stepPrevBtn.removeEventListener("click", onPrev);
                    if (stepNextBtn)
                        stepNextBtn.removeEventListener("click", onNext);
                };
            },
        );

        mm.add("(prefers-reduced-motion: no-preference)", () => {
            // 6D. Hero Entrance (Stagger budget < 500ms, smooth deceleration)
            const heroTl = gsap.timeline({
                defaults: { ease: "power3.out" },
                onComplete: () => {
                    root.querySelectorAll(".line-wrap").forEach((el) => {
                        el.style.overflow = "visible";
                    });
                },
            });
            heroTl
                .from(root.querySelectorAll(".hero-line"), {
                    yPercent: 110,
                    opacity: 0,
                    duration: 0.68,
                    stagger: 0.08,
                })
                .from(
                    root.querySelectorAll(".hero-anim"),
                    { y: 18, opacity: 0, duration: 0.55, stagger: 0.06 },
                    "-=0.45",
                )
                .from(
                    byId("heroStage"),
                    { scale: 0.96, opacity: 0, duration: 0.72 },
                    "-=0.5",
                );

            // Bottom Giant NEEZOR subtle parallax reveal
            const bottomGiantNeezor = byId("bottomGiantNeezor");
            if (bottomGiantNeezor) {
                gsap.fromTo(
                    bottomGiantNeezor,
                    { y: 36, opacity: 0.6 },
                    {
                        y: 0,
                        opacity: 1,
                        ease: "none",
                        scrollTrigger: {
                            trigger: ".cta-footer-stage",
                            start: "top bottom",
                            end: "bottom bottom",
                            scrub: 0.8,
                            refreshPriority: -1,
                        },
                    },
                );
            }

            // Rotating Seal tied to scroll
            gsap.to(root.querySelector(".seal-svg"), {
                rotation: 360,
                ease: "none",
                scrollTrigger: {
                    trigger: root,
                    start: "top top",
                    end: "bottom bottom",
                    scrub: 1.5,
                    refreshPriority: -2,
                },
            });

            // Desktop 3D Stage Tilt (Luxury zero-bounce)
            mm.add(
                "(min-width: 992px) and (hover: hover) and (prefers-reduced-motion: no-preference)",
                () => {
                    const stage = byId("heroStage");
                    const frame = byId("heroDeviceFrame");

                    if (stage && frame) {
                        const onMove = (e) => {
                            const r = stage.getBoundingClientRect();
                            const x = (e.clientX - r.left) / r.width - 0.5;
                            const y = (e.clientY - r.top) / r.height - 0.5;
                            gsap.to(frame, {
                                rotateY: x * 7,
                                rotateX: -y * 7,
                                duration: 0.5,
                                ease: "power3.out",
                            });
                        };
                        const onLeave = () => {
                            gsap.to(frame, {
                                rotateY: 0,
                                rotateX: 0,
                                duration: 0.55,
                                ease: "power3.out",
                            });
                        };
                        stage.addEventListener("mousemove", onMove);
                        stage.addEventListener("mouseleave", onLeave);
                        return () => {
                            stage.removeEventListener("mousemove", onMove);
                            stage.removeEventListener("mouseleave", onLeave);
                        };
                    }
                },
            );

            // Luxury Magnetic CTAs (0% overshoot)
            mm.add(
                "(hover: hover) and (prefers-reduced-motion: no-preference)",
                () => {
                    const magnetics = root.querySelectorAll(".btn-magnetic");
                    const listeners = [];
                    magnetics.forEach((btn) => {
                        const move = (e) => {
                            const r = btn.getBoundingClientRect();
                            gsap.to(btn, {
                                x: (e.clientX - (r.left + r.width / 2)) * 0.14,
                                y: (e.clientY - (r.top + r.height / 2)) * 0.14,
                                duration: 0.28,
                                ease: "power3.out",
                            });
                        };
                        const leave = () => {
                            gsap.to(btn, {
                                x: 0,
                                y: 0,
                                duration: 0.42,
                                ease: "power3.out",
                            });
                        };
                        btn.addEventListener("mousemove", move);
                        btn.addEventListener("mouseleave", leave);
                        listeners.push({ btn, move, leave });
                    });
                    return () => {
                        listeners.forEach(({ btn, move, leave }) => {
                            btn.removeEventListener("mousemove", move);
                            btn.removeEventListener("mouseleave", leave);
                        });
                    };
                },
            );

            // 6E. Reveal-Up Elements (Luxury decelerating curve, subtle distance)
            gsap.utils
                .toArray(root.querySelectorAll(".reveal-up"))
                .forEach((el) => {
                    gsap.from(el, {
                        y: 22,
                        opacity: 0,
                        duration: 0.6,
                        ease: "power3.out",
                        scrollTrigger: {
                            trigger: el,
                            start: "top 88%",
                            once: true,
                            refreshPriority: -1,
                        },
                    });
                });
        });

        ScrollTrigger.sort();
        ScrollTrigger.refresh();
        const refresh = () => ScrollTrigger.refresh();
        window.addEventListener("load", refresh, {
            once: true,
            signal: controller.signal,
        });
        document.fonts.ready.then(() => {
            if (!controller.signal.aborted) refresh();
        });
    }, root);

    return () => {
        controller.abort();
        gsap.killTweensOf(root.querySelectorAll("*"));
        context.revert();
        root.classList.remove("has-pinned-steps");
    };
}

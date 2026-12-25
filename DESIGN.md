# forUs Color Palette

> "Bubblegum Pink":"ff4d80",
> "Strawberry Red":"ff3e41",
> "Rose Punch":"df367c",
> "Vintage Berry":"883955",
> "Vintage Grape":"4c3549"

# forUs Fonts

> <link rel="preconnect" href="https://fonts.googleapis.com">
> <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
> <link href="https://fonts.googleapis.com/css2?family=Noto+Sans:ital,wght@0,100..900;1,100..900&family=Special+Elite&display=swap" rel="stylesheet">

```
Headings: Special Elite
Body: Noto Sans
```

# forUs Font Sizing

```
:root {
  --step--2: clamp(0.7813rem, 0.7759rem + 0.0268vw, 0.8rem);
  --step--1: clamp(0.9375rem, 0.9196rem + 0.0893vw, 1rem);
  --step-0: clamp(1.125rem, 1.0893rem + 0.1786vw, 1.25rem);
  --step-1: clamp(1.35rem, 1.2893rem + 0.3036vw, 1.5625rem);
  --step-2: clamp(1.62rem, 1.5248rem + 0.4759vw, 1.9531rem);
  --step-3: clamp(1.944rem, 1.8019rem + 0.7106vw, 2.4414rem);
  --step-4: clamp(2.3328rem, 2.1274rem + 1.0271vw, 3.0518rem);
  --step-5: clamp(2.7994rem, 2.5093rem + 1.4505vw, 3.8147rem);
}
```

# forUs Spacing

```
:root {
  --space-3xs: clamp(0.3125rem, 0.3125rem + 0vw, 0.3125rem);
  --space-2xs: clamp(0.5625rem, 0.5446rem + 0.0893vw, 0.625rem);
  --space-xs: clamp(0.875rem, 0.8571rem + 0.0893vw, 0.9375rem);
  --space-s: clamp(1.125rem, 1.0893rem + 0.1786vw, 1.25rem);
  --space-m: clamp(1.6875rem, 1.6339rem + 0.2679vw, 1.875rem);
  --space-l: clamp(2.25rem, 2.1786rem + 0.3571vw, 2.5rem);
  --space-xl: clamp(3.375rem, 3.2679rem + 0.5357vw, 3.75rem);
  --space-2xl: clamp(4.5rem, 4.3571rem + 0.7143vw, 5rem);
  --space-3xl: clamp(6.75rem, 6.5357rem + 1.0714vw, 7.5rem);

  /* One-up pairs */
  --space-3xs-2xs: clamp(0.3125rem, 0.2232rem + 0.4464vw, 0.625rem);
  --space-2xs-xs: clamp(0.5625rem, 0.4554rem + 0.5357vw, 0.9375rem);
  --space-xs-s: clamp(0.875rem, 0.7679rem + 0.5357vw, 1.25rem);
  --space-s-m: clamp(1.125rem, 0.9107rem + 1.0714vw, 1.875rem);
  --space-m-l: clamp(1.6875rem, 1.4554rem + 1.1607vw, 2.5rem);
  --space-l-xl: clamp(2.25rem, 1.8214rem + 2.1429vw, 3.75rem);
  --space-xl-2xl: clamp(3.375rem, 2.9107rem + 2.3214vw, 5rem);
  --space-2xl-3xl: clamp(4.5rem, 3.6429rem + 4.2857vw, 7.5rem);

  /* Custom pairs */
  --space-s-l: clamp(1.125rem, 0.7321rem + 1.9643vw, 2.5rem);
}
```

Use font awesome cdn for icons.

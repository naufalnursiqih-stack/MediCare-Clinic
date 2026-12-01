
import Image from "next/image";
import Link from "next/link";

export default function PatientHeader() {
  return (
    <header className="sticky top-0 z-50 border-b border-[#DCE8F3] bg-white/95 backdrop-blur-xl">
      <div className="mx-auto flex h-20 max-w-7xl items-center justify-between px-5 sm:px-8 lg:px-12">

        {/* MEIDAC Logo */}
        <Link
          href="/"
          className="flex shrink-0 items-center"
          aria-label="MEIDAC Patient Portal"
        >
          <Image
            src="/meidac-logo.png"
            alt="MEIDAC Logo"
            width={180}
            height={72}
            priority
            className="h-16 w-auto object-contain"
          />
        </Link>

      </div>
    </header>
  );
}

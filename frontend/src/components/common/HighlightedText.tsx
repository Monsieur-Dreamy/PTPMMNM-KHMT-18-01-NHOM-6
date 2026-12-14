import { AspectPair } from '../../types';
import { buildHighlightSegments } from '../../utils/highlight';

interface HighlightedTextProps {
  content: string;
  pairs: AspectPair[];
  className?: string;
}

export function HighlightedText({ content, pairs, className = '' }: HighlightedTextProps) {
  const segments = buildHighlightSegments(content, pairs);

  return (
    <p className={`leading-relaxed ${className}`}>
      {segments.map((seg, idx) => {
        if (!seg.highlighted) {
          return <span key={idx}>{seg.text}</span>;
        }
        const cls =
          seg.sentiment === 'Positive'
            ? 'ev-positive'
            : seg.sentiment === 'Negative'
            ? 'ev-negative'
            : 'ev-neutral';
        return (
          <mark
            key={idx}
            className={cls}
            title={seg.topics?.join(' + ') ?? seg.sentiment}
          >
            {seg.text}
          </mark>
        );
      })}
    </p>
  );
}
